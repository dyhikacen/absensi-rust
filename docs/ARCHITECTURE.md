# Arsitektur Sistem — Sidecar Monorepo Pattern

Dokumen ini menjelaskan pembagian tanggung jawab layanan dalam monorepo, alur routing *reverse proxy*, manajemen koneksi database bersama, serta alur autentikasi lintas layanan.

## 1. Gambaran Umum Arsitektur Sidecar

```mermaid
flowchart LR
    Mobile["Mobile Flutter (Petugas / OSIS)"]
    WebUser["Browser (Admin / Pengurus Pondok)"]
    Nginx["Nginx Reverse Proxy (:80 / :443)"]
    Laravel["backend-laravel (PHP-FPM / Web & API Auth)"]
    Rust["engine-rust (Axum 127.0.0.1:3000)"]
    MariaDB[("MariaDB: db_absensi_qr")]

    Mobile -->|"POST /api/v1/auth/login\nGET /api/v1/students/offline-cache"| Nginx
    Mobile -->|"POST /api/v1/scan*\nGET /api/v1/health"| Nginx
    WebUser -->|"Web UI (/admin/*, /pondok/*)"| Nginx

    Nginx -->|"Auth, Students Cache & Web UI"| Laravel
    Nginx -->|"/api/v1/scan* & /api/v1/health"| Rust

    Laravel -->|"Migrasi Skema + Eloquent Pool"| MariaDB
    Rust -->|"SQLx Pool Terbatas (DML Only)"| MariaDB
```

Sistem menggunakan pola **Sidecar**: dua layanan backend (`backend-laravel` dan `engine-rust`) berjalan berdampingan pada host yang sama dan mengakses **satu database MariaDB (`db_absensi_qr`)**, dengan pemisahan peran berdasarkan karakteristik beban kerja:

1. **`backend-laravel/` (Control Plane, Web Portal & Scheduler)**
   - Menangani portal web berbasis Blade (Admin, Dashboard Kepala Sekolah Chart.js, Manajemen Kelas & Siswa, Pengaturan Jam Sekolah, dan Portal Izin/Sakit Pengurus Pondok).
   - Menjadi **satu-satunya pemilik migrasi skema database** (`backend-laravel/database/migrations/`).
   - Menjalankan Laravel Scheduler (`routes/console.php`) untuk proses **Auto-Alpa** setelah `auto_alpa_time`.
   - Menyediakan endpoint API autentikasi petugas (`POST /api/v1/auth/login`) dan endpoint unduh data siswa untuk mode offline (`GET /api/v1/students/offline-cache`).

2. **`engine-rust/` (High-Concurrency Scan Data Plane)**
   - Service Rust + Axum + SQLx yang listen secara lokal di `127.0.0.1:3000` (tidak terekspos langsung ke internet publik tanpa reverse proxy).
   - Khusus menangani jalur trafik padat di gerbang sekolah pada jam masuk:
     - `GET /api/v1/health`
     - `POST /api/v1/scan`
     - `POST /api/v1/scan/batch`
   - Dirancang hemat memori (< 25 MB RAM pada beban operasional normal) dengan connection pool terbatas ke MariaDB dan eksekusi anti-panic.
   - **Dilarang** mengubah struktur tabel database.

3. **`mobile-flutter/` (Client Offline-First Petugas Piket)**
   - Dikerjakan setelah `backend-laravel` dan `engine-rust` siap.
   - Memindai kartu QR siswa via kamera perangkat Android, memvalidasi status lokal menggunakan cache SQLite/Hive saat offline, menyimpan antrean dengan `client_scan_uuid` unik, serta melakukan sinkronisasi massal ke `engine-rust`.

---

## 2. Routing Reverse Proxy (Nginx)

Seluruh client (Web Browser maupun Mobile App) berkomunikasi ke satu domain/origin melalui Nginx yang membagi jalur berdasarkan prefix URL:

| Prefix / Path | Method | Tujuan Backend | Keterangan |
| :--- | :--- | :--- | :--- |
| `/api/v1/scan` | `POST` | `http://127.0.0.1:3000` (`engine-rust`) | Scan QR real-time berkonkurensi tinggi |
| `/api/v1/scan/batch` | `POST` | `http://127.0.0.1:3000` (`engine-rust`) | Batch sync antrean offline idempotent |
| `/api/v1/health` | `GET` | `http://127.0.0.1:3000` (`engine-rust`) | Healthcheck kesiapan engine & pool MariaDB |
| `/api/v1/auth/*` | `POST` | PHP-FPM (`backend-laravel`) | Login petugas & penerbitan JWT HS256 |
| `/api/v1/students/*` | `GET` | PHP-FPM (`backend-laravel`) | Unduh cache siswa aktif untuk mode offline |
| `/`, `/login`, `/admin/*`, `/pondok/*` | `GET/POST/PUT/DELETE` | PHP-FPM (`backend-laravel`) | Web UI Admin, Kepala Sekolah, & Pengurus Pondok |

### Contoh Konfigurasi Routing Lokasi Nginx
```nginx
location = /api/v1/health {
    proxy_pass http://127.0.0.1:3000;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
}

location ^~ /api/v1/scan {
    proxy_pass http://127.0.0.1:3000;
    proxy_http_version 1.1;
    proxy_set_header Host $host;
    proxy_set_header X-Real-IP $remote_addr;
    proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
    proxy_set_header X-Forwarded-Proto $scheme;
    proxy_read_timeout 15s;
}

location / {
    try_files $uri $uri/ /index.php?$query_string;
}
```
> **Catatan Pengembangan Lokal**: Pada tahap pengembangan lokal tanpa Nginx (misal Laragon), aplikasi mobile dapat diarahkan ke port Laravel untuk `/api/v1/auth/*` & `/api/v1/students/*` atau melalui virtual host Nginx lokal yang meneruskan `/api/v1/scan*` dan `/api/v1/health` ke `127.0.0.1:3000`.

---

## 3. Komunikasi Database Bersama (`db_absensi_qr`)

1. **Pemisahan Hak Tanggung Jawab**:
   - `backend-laravel` memegang seluruh definisi DDL (`migrations`) dan melakukan operasi CRUD penuh pada ke-6 tabel.
   - `engine-rust` melakukan query baca pada `students` & `attendance_settings`, serta baca/tulis pada `attendances`.
2. **Manajemen Connection Pool**:
   - Kedua layanan berbagi batas `max_connections` server MariaDB (default MariaDB umumnya 151 koneksi).
   - `engine-rust` membatasi pool SQLx melalui variabel `DB_MAX_CONNECTIONS` (disarankan `10`–`20`) agar PHP-FPM workers dan Laravel Scheduler tetap memiliki ruang koneksi yang cukup.
3. **Konsistensi Waktu & Zona Waktu**:
   - Database menyimpan waktu sesuai konfigurasi aplikasi (`Asia/Jakarta` atau zona waktu di `attendance_settings.timezone`).
   - Evaluasi `attendance_date` dan perbandingan terhadap `late_threshold_time` wajib mengacu pada `attendance_settings.timezone` yang sama baik di Laravel Scheduler maupun di `engine-rust`.

---

## 4. Keamanan & Alur Autentikasi Lintas Layanan

1. **Autentikasi Web (`admin` & `pengurus_pondok`)**:
   - Menggunakan Laravel Session Cookie + CSRF Token + middleware `role`.
2. **Autentikasi API Mobile (`petugas` & `admin`)**:
   - `mobile-flutter` mengirim email & password ke `POST /api/v1/auth/login` pada `backend-laravel`.
   - Laravel memverifikasi password (`bcrypt`/`argon2id`), memastikan `users.is_active = true` dan `role IN ('petugas', 'admin')`, lalu menandatangani **JWT HS256** menggunakan `JWT_SECRET`, `JWT_ISSUER`, dan `JWT_AUDIENCE`.
   - Saat petugas mengirim request scan ke `engine-rust`, Rust memverifikasi tanda tangan JWT **secara stateless** tanpa perlu memanggil Laravel atau melakukan query sesi ke tabel `sessions`, sehingga throughput scan tetap sangat cepat.
   - Token JWT pada Flutter wajib disimpan di `flutter_secure_storage`.
