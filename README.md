# Sistem Absensi QR Sekolah & Pondok

Sistem absensi sekolah terpadu berbasis **QR Code** dengan arsitektur **Sidecar Monorepo** (`backend-laravel` + `engine-rust` + `mobile-flutter` + `MariaDB`). Dirancang khusus untuk lingkungan sekolah yang memiliki siswa reguler maupun **santri pondok pesantren** (yang tidak membawa ponsel pribadi ke sekolah), kondisi koneksi gerbang yang tidak selalu stabil (**offline-first**), serta akses pemantauan langsung oleh **Orang Tua / Wali Siswa**.

---

## Arsitektur Sistem (Sidecar Monorepo)

```mermaid
flowchart LR
    WebAdmin["Browser (Admin / Kepala Sekolah / Pengurus Pondok)"]
    MobileStaff["Flutter Mobile (Mode Petugas Piket)"]
    MobileParent["Flutter Mobile (Mode Orang Tua / Wali)"]
    Nginx["Nginx Reverse Proxy (:80 / :443)"]
    Laravel["backend-laravel (PHP-FPM / Web UI, Auth & Parent Portal)"]
    Rust["engine-rust (Axum 127.0.0.1:3000 / Scan Engine)"]
    MariaDB[("MariaDB: db_absensi_qr")]

    WebAdmin -->|"Web UI (/admin/*, /pondok/*)"| Nginx
    MobileStaff -->|"POST /api/v1/auth/login\nGET /api/v1/students/offline-cache"| Nginx
    MobileStaff -->|"POST /api/v1/scan*\nGET /api/v1/health"| Nginx
    MobileParent -->|"POST /api/v1/parent/login\nGET /api/v1/parent/dashboard"| Nginx

    Nginx -->|"Auth, Cache, Parent Portal & Web UI"| Laravel
    Nginx -->|"/api/v1/scan* & /api/v1/health"| Rust

    Laravel -->|"Migrasi Skema + Eloquent + Scheduler"| MariaDB
    Rust -->|"SQLx Pool Terbatas (DML Only)"| MariaDB
```

### Struktur Direktori Monorepo

| Direktori | Peran Utama | Teknologi |
| :--- | :--- | :--- |
| [`backend-laravel/`](backend-laravel/) | Portal Web Admin & Kepala Sekolah, Portal Pengurus Pondok, manajemen kelas/siswa & import CSV/Excel, autentikasi JWT petugas, Portal API Orang Tua (Sanctum), cron scheduler Auto-Alpa, serta pemilik tunggal migrasi database. | PHP 8.3+, Laravel 13, Laravel Sanctum, Blade + Tailwind CSS + Chart.js |
| [`engine-rust/`](engine-rust/) | Service sidecar berkonkurensi tinggi di `127.0.0.1:3000` untuk validasi scan QR real-time (`POST /api/v1/scan`), sinkronisasi batch offline idempotent (`POST /api/v1/scan/batch`), dan health check (`GET /api/v1/health`). | Rust (2024), Axum 0.8, SQLx 0.8, Tokio |
| [`mobile-flutter/`](mobile-flutter/) | Aplikasi Android multifungsi satu pintu untuk **Petugas Piket/OSIS** (scan QR beruntun online & offline-first) dan **Orang Tua / Wali** (pemantauan kehadiran anak & multi-anak). | Flutter, Material UI, `mobile_scanner`, `sqflite`, `flutter_secure_storage`, `shared_preferences` |
| [`docs/`](docs/) | *Single Source of Truth* dokumentasi teknis: PRD, arsitektur, ERD, kontrak API, desain UI, dan spesifikasi environment. | Markdown & Mermaid |

---

## Fitur Utama

### 1. Portal Web & Control Plane (`backend-laravel/`)
- **RBAC Web (`admin` & `pengurus_pondok`)**:
  - **Admin / Kepala Sekolah (`/admin/*`)**:
    - Dashboard ringkasan harian dan grafik **Chart.js** Top 10 Siswa Paling Sering Terlambat & Top 10 Siswa Paling Sering Alpa.
    - Manajemen kelas (`classes`) dan siswa (`students`), penandaan status skorsing (`is_suspended`), serta pembuatan/reset `qr_token` dan halaman cetak kartu QR (`qrcodejs`).
    - Statistik kehadiran individu per siswa (`/admin/students/{student}/statistik`) dengan filter bulan/tahun atau rentang tanggal serta navigasi cepat antar-siswa.
    - Monitoring absensi harian (`/admin/attendances`) dengan auto-submit filter tanggal, status, kelas, dan tipe siswa.
    - Pengaturan jam operasional sekolah (`/admin/settings`: `check_in_start`, `late_threshold_time`, `auto_alpa_time`, `is_school_day`).
  - **Pengurus Pondok (`/pondok/izin`)**:
    - Pencatatan pengajuan `izin` dan `sakit` khusus untuk santri berstatus `pondok` (`student_type = 'pondok'`) dalam rentang tanggal, yang otomatis melakukan upsert ke tabel `attendances` (`source = 'pondok_web'`) agar santri terhindar dari Auto-Alpa dan scan ganda.
- **Auto-Alpa Terjadwal (`attendance:auto-alpa`)**:
  - Terdaftar di [`backend-laravel/routes/console.php`](backend-laravel/routes/console.php), berjalan secara idempotent setelah `auto_alpa_time` saat `is_school_day = true` untuk menandai siswa aktif yang belum memiliki catatan kehadiran hari itu sebagai `alpa`.
- **Import Data Siswa CSV & Excel (`.xlsx`)**:
  - Mendukung upload `.csv`, `.txt`, maupun `.xlsx` (parser PHP native menggunakan `zlib` + `SimpleXML`) beserta download template CSV di `/admin/students/import`.
  - Normalisasi otomatis kolom tanggal lahir (`birth_date` / `tanggal_lahir`) dari format `YYYY-MM-DD`, `YYYY/MM/DD`, `DD/MM/YYYY`, `DD-MM-YYYY`, hingga serial numerik tanggal Excel.

### 2. High-Concurrency QR Scan Engine (`engine-rust/`)
- Berjalan lokal di `127.0.0.1:3000` di balik Nginx Reverse Proxy tanpa melakukan DDL ke MariaDB.
- **`POST /api/v1/scan`**: Memverifikasi JWT `HS256` (`petugas` / `admin`), menolak token tidak valid (`404 DENIED_INVALID_QR`), siswa dalam masa skorsing (`403 DENIED_SUSPENDED`), dan scan ganda di tanggal yang sama (`409 DENIED_ALREADY_RECORDED`, termasuk proteksi *race condition* duplicate key `1062`), serta menentukan status `hadir` vs `telat` terhadap `late_threshold_time`.
- **`POST /api/v1/scan/batch`**: Sinkronisasi massal antrean offline dari perangkat petugas secara **idempotent** berdasarkan `client_scan_uuid` dengan pencatatan `source = 'rust_offline_sync'`.

### 3. Portal Orang Tua / Wali & Mode Pantau Mobile (`backend-laravel/` + `mobile-flutter/`)
- **Kredensial Login Orang Tua (NIS + Tanggal Lahir `DDMMYY`)**:
  - Secara default, PIN akses orang tua dihitung otomatis dari `birth_date` siswa dengan format 6 digit **`DDMMYY`** (contoh: tanggal lahir `2007-08-17` menjadi `170807`).
  - Admin dapat melihat tanggal lahir & PIN aktif di daftar siswa dan halaman statistik siswa (`/admin/students/{student}/statistik`), serta dapat memberikan **PIN kustom 6 digit (`parent_pin`)** sebagai override opsional atau mengembalikannya ke default `DDMMYY`.
  - Input login membersihkan karakter pemisah non-angka secara otomatis (misal `17/08/07` atau `17-08-07` dikirim bersih sebagai `170807`).
- **API Sanctum & Proteksi Anti-IDOR**:
  - `POST /api/v1/parent/login`: Memvalidasi NIS + PIN terhadap siswa aktif yang sudah memiliki tanggal lahir / PIN override, lalu menerbitkan token **Laravel Sanctum** dengan ability `['parent:read']`.
  - `GET /api/v1/parent/dashboard`: Mengambil profil anak, status kehadiran hari ini (`Hadir`, `Terlambat`, `Izin`, `Sakit`, `Alpa`, atau `Belum Scan`), ringkasan statistik bulanan (`?month=MM&year=YYYY`), dan riwayat harian secara ketat dari `$request->user()` (token Sanctum) sehingga parameter `student_id` di URL tidak pernah dipakai (*anti-IDOR*).
  - `POST /api/v1/parent/logout`: Mencabut token Sanctum aktif.
- **Aplikasi Mobile (`mobile-flutter/`)**:
  - Secara default terhubung ke origin produksi `https://absensi.satrio-portofolio.online` (dengan fitur auto-migrasi URL lama dan menu pengaturan server lanjutan tersembunyi lewat ikon gear atau ketuk judul 5x).
  - **Login Multi-Peran (`LoginScreen`)**: Segmented toggle bersih antara **Petugas Piket** (menuju `HomeScreen` & pemindai kamera QR) dan **Orang Tua / Wali** (input NIS + Tanggal Lahir Anak `DDMMYY` menuju `ParentDashboardScreen`).
  - **Penyimpanan Lokal Aman**: Role aktif, daftar profil multi-anak, dan cache snapshot dashboard offline disimpan di `SharedPreferences`, sedangkan seluruh token JWT petugas & token Sanctum tiap anak disimpan terenkripsi menggunakan `FlutterSecureStorage`.
  - **Dashboard Pantau Anak (`ParentDashboardScreen`)**: Desain datar monokrom/slate tanpa gradasi dan tanpa emoji (maksimal 2 aksen status tegas), dukungan **Ganti / Tambah Anak** pada satu perangkat, **Kartu Status Hari Ini**, filter Bulan & Tahun dengan progress bar datar dan grid 4 metrik, riwayat harian, `RefreshIndicator` (pull-to-refresh), serta fallback tampilan data tersimpan terakhir saat koneksi terputus.

---

## Ringkasan Endpoint API (`v1`)

| Method | Endpoint | Layanan | Autentikasi | Fungsi |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | Laravel | Public | Login petugas/admin & penerbitan JWT `HS256` |
| `GET` | `/api/v1/students/offline-cache` | Laravel | Bearer JWT (`petugas`/`admin`) | Unduh snapshot siswa aktif & jadwal sekolah untuk cache offline |
| `POST` | `/api/v1/parent/login` | Laravel | Public | Login orang tua (NIS + PIN `DDMMYY` / override) & token Sanctum |
| `GET` | `/api/v1/parent/dashboard` | Laravel | Bearer Sanctum (`parent:read`) | Data anak, status hari ini, statistik bulanan & riwayat |
| `POST` | `/api/v1/parent/logout` | Laravel | Bearer Sanctum (`parent:read`) | Pencabutan token Sanctum orang tua aktif |
| `GET` | `/api/v1/health` | Rust | Public | Cek status kesiapan sidecar & koneksi MariaDB |
| `POST` | `/api/v1/scan` | Rust | Bearer JWT (`petugas`/`admin`) | Validasi & pencatatan scan kartu QR real-time |
| `POST` | `/api/v1/scan/batch` | Rust | Bearer JWT (`petugas`/`admin`) | Sinkronisasi antrean offline idempotent per `client_scan_uuid` |

Spesifikasi lengkap JSON request/response tersedia di [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md).

---

## Panduan Setup & Menjalankan Proyek

> **Keamanan Environment**: Jangan pernah melakukan commit file `.env` atau menuliskan nilai rahasia (`APP_KEY`, `DB_PASSWORD`, `JWT_SECRET`) ke repositori. Rujuk seluruh daftar variabel pada [`docs/ENV_SPEC.md`](docs/ENV_SPEC.md).

### 1. Database & Backend Laravel (`backend-laravel/`)
```powershell
cd backend-laravel
composer install
Copy-Item .env.example .env
php artisan key:generate
# Sesuaikan DB_* dan JWT_SECRET pada .env sesuai docs/ENV_SPEC.md
php artisan migrate --seed
php artisan serve --port=8000
```
Untuk mengaktifkan jadwal cron Auto-Alpa di server produksi:
```bash
* * * * * cd /path/to/backend-laravel && php artisan schedule:run >> /dev/null 2>&1
```

### 2. Rust Sidecar Engine (`engine-rust/`)
```powershell
cd engine-rust
Copy-Item .env.example .env
# Pastikan DATABASE_URL dan JWT_SECRET sama persis dengan backend-laravel/.env
cargo run --release
```
Engine akan mendengarkan pada `127.0.0.1:3000` untuk menerima trafik `/api/v1/scan*` dan `/api/v1/health` dari Nginx.

### 3. Aplikasi Mobile Flutter (`mobile-flutter/`)
```powershell
cd mobile-flutter
flutter pub get
flutter run
# Atau override origin API saat pengembangan lokal:
# flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000 --dart-define=RUST_BASE_URL=http://10.0.2.2:3000
```

---

## Pengujian & Verifikasi

- **Laravel (`backend-laravel/`)**:
  ```powershell
  cd backend-laravel
  php artisan test
  ```
  *(Pastikan layanan MariaDB aktif dan database uji pada `phpunit.xml` siap; `php artisan test --testsuite=Unit` dapat dijalankan tanpa koneksi database aktif.)*
- **Rust (`engine-rust/`)**:
  ```powershell
  cd engine-rust
  cargo check
  cargo test
  ```
- **Flutter (`mobile-flutter/`)**:
  ```powershell
  cd mobile-flutter
  flutter analyze
  flutter test
  ```

---

## Indeks Dokumentasi Teknis
- Konstitusi & Aturan Utama Monorepo: [`GEMINI.md`](GEMINI.md)
- Kebutuhan Produk & Batasan MVP: [`docs/PRD.md`](docs/PRD.md)
- Arsitektur Sidecar & Routing Nginx: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- Skema Database MariaDB (ERD): [`docs/ERD.md`](docs/ERD.md)
- Kontrak API JSON & JWT/Sanctum: [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md)
- Panduan Desain UI/UX Monokrom & Mobile-First: [`docs/DESIGN.md`](docs/DESIGN.md)
- Spesifikasi Environment Variables: [`docs/ENV_SPEC.md`](docs/ENV_SPEC.md)
