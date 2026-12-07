# Environment Variables Specification (`ENV_SPEC.md`)

Dokumen ini mendaftar seluruh variabel environment resmi untuk `backend-laravel/` dan `engine-rust/` (serta parameter build untuk `mobile-flutter/`).  
**Peringatan Keras**: Jangan pernah menuliskan nilai rahasia produksi (`APP_KEY`, `DB_PASSWORD`, `JWT_SECRET`) ke dalam file kode sumber, Git, atau dokumentasi ini. Seluruh nilai sensitif pada contoh di bawah menggunakan placeholder.

---

## 1. Variabel Wajib Tersinkronisasi Antar-Layanan
Nilai variabel berikut **HARUS IDENTIK** antara `backend-laravel/.env` dan `engine-rust/.env` agar koneksi database dan verifikasi token JWT berjalan konsisten:

| Variabel | Layanan Terkait | Contoh Nilai / Format | Keterangan |
| :--- | :--- | :--- | :--- |
| `DB_HOST` | Laravel & Rust | `127.0.0.1` | Host server MariaDB |
| `DB_PORT` | Laravel & Rust | `3306` | Port MariaDB |
| `DB_DATABASE` | Laravel & Rust | `db_absensi_qr` | Nama database tunggal proyek |
| `DB_USERNAME` | Laravel & Rust | `absensi_user` | Username MariaDB |
| `DB_PASSWORD` | Laravel & Rust | `CHANGE_ME_STRONG_DB_PASSWORD` | Password user MariaDB |
| `JWT_SECRET` | Laravel & Rust | `CHANGE_ME_MIN_32_CHARS_RANDOM_HEX_SECRET` | Secret HS256 minimal 32 byte acak |
| `JWT_ISSUER` | Laravel & Rust | `absensi-qr-auth` | Nilai klaim `iss` JWT |
| `JWT_AUDIENCE` | Laravel & Rust | `absensi-qr-clients` | Nilai klaim `aud` JWT |

---

## 2. Konfigurasi `backend-laravel/.env`

| Variabel | Wajib | Default / Contoh Aman | Keterangan |
| :--- | :--- | :--- | :--- |
| `APP_NAME` | Ya | `"Absensi QR Sekolah & Pondok"` | Nama aplikasi web |
| `APP_ENV` | Ya | `local` / `production` | Mode lingkungan aplikasi |
| `APP_KEY` | Ya | `base64:GENERATE_WITH_ARTISAN_KEY_GENERATE` | Kunci enkripsi Laravel (`php artisan key:generate`) |
| `APP_DEBUG` | Ya | `true` (lokal) / `false` (produksi) | **Wajib `false`** di produksi agar stack trace tidak bocor |
| `APP_URL` | Ya | `http://localhost:8000` | Base URL web Laravel |
| `APP_TIMEZONE` | Ya | `Asia/Jakarta` | Zona waktu default runtime PHP/Laravel |
| `APP_LOCALE` | Tidak | `id` | Bahasa default aplikasi & validasi |
| `DB_CONNECTION` | Ya | `mariadb` | Driver database MariaDB |
| `DB_HOST` | Ya | `127.0.0.1` | Host MariaDB |
| `DB_PORT` | Ya | `3306` | Port MariaDB |
| `DB_DATABASE` | Ya | `db_absensi_qr` | Nama database proyek |
| `DB_USERNAME` | Ya | `absensi_user` | Username database |
| `DB_PASSWORD` | Ya | `CHANGE_ME_STRONG_DB_PASSWORD` | Password database |
| `SESSION_DRIVER` | Ya | `database` | Driver penyimpanan session web (`admin` & `pengurus_pondok`) |
| `SESSION_LIFETIME` | Tidak | `120` | Durasi idle session web (menit) |
| `CACHE_STORE` | Ya | `database` | Store cache & lock scheduler `withoutOverlapping()` |
| `QUEUE_CONNECTION` | Tidak | `database` | Koneksi antrean internal |
| `LOG_CHANNEL` | Tidak | `stack` | Kanal pencatatan log Laravel |
| `LOG_LEVEL` | Tidak | `debug` (lokal) / `warning` (produksi) | Level log aplikasi |
| `JWT_SECRET` | Ya | `CHANGE_ME_MIN_32_CHARS_RANDOM_HEX_SECRET` | Kunci penandatanganan HS256 untuk API login petugas |
| `JWT_ISSUER` | Ya | `absensi-qr-auth` | Klaim `iss` JWT |
| `JWT_AUDIENCE` | Ya | `absensi-qr-clients` | Klaim `aud` JWT |
| `JWT_TTL_MINUTES` | Ya | `1440` | Masa berlaku JWT petugas (menit, default 24 jam) |

---

## 3. Konfigurasi `engine-rust/.env`

| Variabel | Wajib | Default / Contoh Aman | Keterangan |
| :--- | :--- | :--- | :--- |
| `SERVER_HOST` | Ya | `127.0.0.1` | Host lokal bind HTTP server Axum di belakang Nginx |
| `SERVER_PORT` | Ya | `3000` | Port lokal bind HTTP server Axum |
| `RUST_LOG` | Tidak | `engine_rust=info,tower_http=info` | Filter level logging `tracing-subscriber` |
| `DATABASE_URL` | Ya | `mysql://absensi_user:CHANGE_ME@127.0.0.1:3306/db_absensi_qr` | Connection string SQLx ke MariaDB (password di-URL-encode bila ada karakter khusus) |
| `DB_MAX_CONNECTIONS` | Tidak | `10` | Batas maksimum koneksi pool SQLx agar hemat RAM dan tidak memonopoli MariaDB |
| `DB_MIN_CONNECTIONS` | Tidak | `2` | Koneksi minimum idle pool SQLx |
| `DB_ACQUIRE_TIMEOUT_SECS` | Tidak | `3` | Batas waktu tunggu perolehan koneksi dari pool (detik) |
| `JWT_SECRET` | Ya | `CHANGE_ME_MIN_32_CHARS_RANDOM_HEX_SECRET` | Kunci verifikasi HS256 (wajib sama persis dengan Laravel) |
| `JWT_ISSUER` | Tidak | `absensi-qr-auth` | Nilai klaim `iss` (jika diisi, wajib cocok dengan token) |
| `JWT_AUDIENCE` | Tidak | `absensi-qr-clients` | Nilai klaim `aud` (jika diisi, wajib cocok dengan token) |
| `MAX_BATCH_SIZE` | Tidak | `500` | Batas maksimum item pada `POST /api/v1/scan/batch` per request |

---

## 4. Parameter Build `mobile-flutter/` (Tahap Berikutnya)
Aplikasi Flutter tidak membaca file `.env` server di perangkat, melainkan menggunakan compile-time `--dart-define`:
- `API_BASE_URL` — Base URL origin Nginx server sekolah (misal `https://absensi.sekolah.sch.id` atau `http://10.0.2.2` saat emulator lokal).
- `BATCH_SYNC_CHUNK_SIZE` — Ukuran potongan pengiriman antrean offline ke `POST /api/v1/scan/batch` (default `100`, tidak boleh melebihi `MAX_BATCH_SIZE`).

---

## 5. Cara Pembuatan Rahasia Lokal Aman
- `APP_KEY`: jalankan `php artisan key:generate` di direktori `backend-laravel/`.
- `JWT_SECRET`: buat minimal 32 byte acak (64 karakter hex), misalnya dengan perintah PHP CLI atau OpenSSL di terminal lokal, lalu salin ke `.env` Laravel dan `.env` Rust secara bersamaan.
