# Security Rules — Lintas Layanan (Laravel, Rust, Flutter)

Aturan ini bersifat wajib (*mandatory*) bagi seluruh agen dan pengembang yang memodifikasi `backend-laravel/`, `engine-rust/`, maupun `mobile-flutter/`.

## 1. Larangan Hardcode Rahasia & Kebocoran `.env`
- **Dilarang keras** menuliskan kredensial database (`DB_PASSWORD`, `DATABASE_URL`), `APP_KEY`, `JWT_SECRET`, API key, atau password akun seed produksi secara langsung di kode sumber, komentar, tes otomatis, atau dokumentasi.
- File `.env` pada setiap layanan wajib masuk `.gitignore` dan tidak boleh pernah di-commit ke Git atau ditampilkan dalam log/error response.
- Seluruh konfigurasi sensitif wajib diambil melalui mekanisme environment yang terdokumentasi di `docs/ENV_SPEC.md` (`config()` di Laravel, `std::env` / `dotenvy` di Rust).
- Contoh nilai pada `.env.example` dan dokumentasi wajib menggunakan placeholder aman (misal `CHANGE_ME_STRONG_SECRET`), bukan nilai asli.

## 2. Konsistensi & Validasi JWT Antar-Layanan
- `backend-laravel` (penerbit token pada `POST /api/v1/auth/login`) dan `engine-rust` (pemverifikasi token pada `POST /api/v1/scan*`) wajib menggunakan **algoritma simetris `HS256`** dengan `JWT_SECRET`, `JWT_ISSUER`, dan `JWT_AUDIENCE` yang identik.
- `engine-rust` wajib melakukan validasi penuh atas:
  1. Signature HMAC-SHA256 menggunakan `JWT_SECRET` (menolak `alg: none` atau algoritma lain).
  2. Klaim waktu `exp` (kedaluwarsa) dan `iat` (dengan toleransi clock skew minimal, maksimal 30 detik).
  3. Klaim `iss` dan `aud` sesuai konfigurasi environment.
  4. Klaim `role`: hanya role `petugas` atau `admin` yang diizinkan memanggil endpoint scan (`/api/v1/scan` dan `/api/v1/scan/batch`); role `pengurus_pondok` wajib ditolak dengan HTTP `403 Forbidden`.
- Token JWT yang kedaluwarsa, rusak, atau tidak memiliki role yang sah wajib ditolak dengan HTTP `401 Unauthorized` atau `403 Forbidden` dalam format JSON standar.

## 3. Validasi Input Ketat & Sanitasi Query
- **Laravel**: Seluruh input HTTP wajib melalui `FormRequest` (atau validasi eksplisit terstruktur) dengan tipe data, panjang maksimum, format (`uuid`, `date`, `email`), dan nilai enum yang ketat. Dilarang menggunakan `$request->all()` langsung ke `Model::create()` atau `Model::update()`; gunakan `$request->validated()` dan properti `$fillable` yang terdefinisi jelas pada Model.
- **Rust**: Seluruh payload JSON wajib dideserialisasi menggunakan `serde` ke struct bertipe ketat (`#[serde(deny_unknown_fields)]` disarankan pada DTO input), lalu divalidasi panjang string, format UUID v4 (`client_scan_uuid`), format ISO 8601 (`scanned_at`), serta batas ukuran array batch (`MAX_BATCH_SIZE`, default maks `500` item).
- **Anti SQL Injection**:
  - Laravel wajib menggunakan Eloquent ORM atau Query Builder dengan parameter binding. Dilarang menyambung variabel user ke `DB::raw()`, `whereRaw()`, atau `orderByRaw()` tanpa binding/whitelist.
  - Rust (`SQLx`) wajib menggunakan query terparameter (`sqlx::query!` / `sqlx::query_as!` atau `.bind(...)`). Dilarang keras membuat query SQL dengan `format!()` yang menyisipkan input pengguna.

## 4. Perlindungan Data, Race Condition & Error Handling
- **Proteksi Scan Ganda / Race Condition**: Ketergantungan validasi tidak boleh hanya mengandalkan pengecekan `SELECT` di memori aplikasi. Integritas harian wajib dikunci oleh constraint database `UNIQUE KEY uq_attendances_student_date (student_id, attendance_date)` dan `UNIQUE KEY uq_attendances_client_scan_uuid (client_scan_uuid)`.
- **Qr Token**: Kartu QR pelajar harus berisi `qr_token` acak/unik yang sulit ditebak (minimal 32 karakter acak/hex atau UUID), bukan `students.id` berurutan.
- **Error Handling Aman**:
  - Mode produksi (`APP_DEBUG=false` di Laravel, release build & structured logging di Rust) dilarang mengembalikan stack trace, nama file sistem, detail query SQL, atau error internal database ke client API/web.
  - Log detail kesalahan internal cukup dicatat pada log server (`storage/logs/laravel.log` atau `tracing::error!` di Rust) tanpa mencatat password atau raw JWT token.
- **RBAC Web & CSRF**: Seluruh route web Laravel wajib menggunakan proteksi session + CSRF bawaan Laravel dan middleware otorisasi role (`admin` vs `pengurus_pondok`) agar `pengurus_pondok` tidak dapat mengakses menu master/pengaturan admin atau mengubah status `is_suspended`.
