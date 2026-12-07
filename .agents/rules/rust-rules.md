# Rust Rules — Standar Pengembangan `engine-rust/`

Service `engine-rust/` bertugas sebagai *Sidecar Engine* berlatensi rendah dan hemat memori untuk menangani validasi scan QR dan batch sync offline. Seluruh kode Rust wajib mematuhi aturan berikut.

## 1. Stack & Struktur Layanan
- **Framework & Library**: Rust (Edition 2024), `axum` (HTTP server & routing), `tokio` (async runtime), `sqlx` (MySQL/MariaDB driver dengan connection pool & runtime parameterized queries), `serde` / `serde_json`, `jsonwebtoken` (HS256), `chrono` (penanganan tanggal & offset `+07:00` Asia/Jakarta), `dotenvy`, `tower-http`, `tracing` + `tracing-subscriber`.
- **Alamat Bind**: Wajib bind pada alamat lokal dari environment (`SERVER_HOST` default `127.0.0.1`, `SERVER_PORT` default `3000`) di belakang reverse proxy Nginx; jangan hardcode alamat maupun port.
- **Ruang Lingkup Endpoint**: Hanya melayani `GET /api/v1/health`, `POST /api/v1/scan`, dan `POST /api/v1/scan/batch`.

## 2. Anti-Panic Mutlak (Larangan `.unwrap()` & `.expect()`)
- **DILARANG KERAS** menggunakan `.unwrap()`, `.expect()`, `panic!()`, `unreachable!()`, atau indexing slice mentah (`arr[i]`) yang berisiko panic di seluruh kode runtime request handler, middleware auth, parser tanggal/UUID, dan lapisan repository/database!
- **Wajib `Result<T, AppError>`**:
  - Setiap handler Axum wajib mengembalikan `Result<Json<...>, AppError>` (atau custom response enum) di mana `AppError` mengimplementasikan `axum::response::IntoResponse`.
  - Seluruh error (JWT invalid, JSON malformed, koneksi DB putus, transaksi gagal, input di luar batas) wajib dikonversi secara aman menjadi HTTP status code yang tepat dan payload JSON standar sesuai `docs/API_CONTRACT.md` tanpa membocorkan detail SQL, panic message, atau stack trace ke client.
- Penggunaan `.expect()` hanya dapat ditoleransi *sebelum* server HTTP menerima traffic (misal saat bootstrap inisialisasi awal di `main()` jika config wajib tidak ada, itupun lebih disarankan mengembalikan `Result` dari `main()` agar keluar rapi dengan log error terstruktur).

## 3. Manajemen Connection Pool & Memori
- Gunakan `sqlx::mysql::MySqlPoolOptions` dengan batas pool yang terukur melalui environment (`DB_MAX_CONNECTIONS`, default `10`–`20`, `DB_MIN_CONNECTIONS`, dan `acquire_timeout` singkat misal `3`–`5` detik) agar `engine-rust` bersama `backend-laravel` tidak pernah kehabisan batas `max_connections` MariaDB dan konsumsi RAM tetap ringan (< 25 MB saat idle/beban wajar).
- Seluruh batch request (`POST /api/v1/scan/batch`) wajib dibatasi ukurannya (`MAX_BATCH_SIZE`, default `500` item) untuk menghindari lonjakan alokasi memori dan lock transaksi database yang terlalu lama.

## 4. Transaksi, Race Condition & Idempotency
- **Single Scan (`POST /api/v1/scan`)**:
  1. Cari siswa aktif (`is_active = 1`) berdasarkan `qr_token` yang di-join dengan `classes`:
     - Tidak ada -> `404 DENIED_INVALID_QR` (`decision: "DENIED"`, `audio_cue: "alert_red"`).
     - `is_suspended == true` -> `403 DENIED_SUSPENDED` (`decision: "DENIED"`, `audio_cue: "alert_red"`, sertakan `suspension_reason` pada pesan).
  2. Konversi `scanned_at` (atau waktu server jika `null`) ke zona waktu sekolah (`Asia/Jakarta` / `+07:00`) untuk mendapatkan `attendance_date` (`YYYY-MM-DD`) dan `check_in_time` (`HH:MM:SS`).
  3. Cek apakah `(student_id, attendance_date)` sudah tercatat -> jika ya, kembalikan `409 Conflict` (`decision: "DENIED"`, `reason_code: "DENIED_ALREADY_RECORDED"`, `audio_cue: "warning"`, sertakan status existing seperti `izin`/`sakit`/`hadir`).
  4. Ambil `late_threshold_time` dari `attendance_settings` (default `07:00:00` jika kosong) untuk evaluasi `hadir` (`ALLOWED_ON_TIME`, `audio_cue: "success"`) vs `telat` (`ALLOWED_LATE`, `audio_cue: "warning"`).
  5. Jalankan `INSERT INTO attendances (...)` (`source = 'rust_scan'`, `verified_by = user_id_dari_jwt`) dan tangkap error *Unique Key Violation* MariaDB (`ER_DUP_ENTRY` / SQLSTATE `23000` / error code `1062`) secara eksplisit dengan mengembalikan `409 Conflict` (`DENIED_ALREADY_RECORDED`).
- **Batch Sync (`POST /api/v1/scan/batch`)**:
  - Proses setiap item secara berurutan menggunakan `attendance_date` & `check_in_time` aktual dari `scanned_at`, serta `source = 'rust_offline_sync'`.
  - Wajib **idempotent**: jika `client_scan_uuid` sudah ada di `attendances`, lewati dan tambah hitungan `skipped_duplicates`.
  - Siswa tidak ditemukan/nonaktif (`DENIED_INVALID_QR`), `is_suspended = true` (`DENIED_SUSPENDED`), atau sudah tercatat pada `attendance_date` tersebut (`DENIED_ALREADY_RECORDED`) tidak dimasukkan ke `attendances` dan dicatat pada daftar `errors`.
  - Kembalikan ringkasan `{ "status": "success", "processed", "inserted", "skipped_duplicates", "errors" }`.

## 5. Larangan DDL & Verifikasi Wajib
- `engine-rust` **dilarang keras** menjalankan `CREATE TABLE`, `ALTER TABLE`, `DROP TABLE`, atau menggunakan `sqlx::migrate!`.
- Setiap selesai mengubah `engine-rust/`, wajib jalankan `cargo check` dan `cargo test` di dalam folder `engine-rust/`.
