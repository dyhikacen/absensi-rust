---
name: security-audit
description: Checklist audit keamanan wajib setelah menyelesaikan fitur atau perubahan pada backend-laravel, engine-rust, maupun mobile-flutter. Memeriksa kebocoran rahasia/.env, RBAC, validasi input, proteksi duplicate scan/race condition, dan keamanan error response.
---

# SOP Audit Keamanan Pasca Fitur (`security-audit`)

Jalankan seluruh checklist di bawah ini setelah menyelesaikan implementasi fitur baru, migrasi, endpoint API, atau perubahan autentikasi/otorisasi sebelum melaporkan bahwa pekerjaan selesai.

## 1. Audit Rahasia & Konfigurasi `.env`
- [ ] Pastikan tidak ada nilai asli `APP_KEY`, `DB_PASSWORD`, `JWT_SECRET`, atau password user yang ter-hardcode di file PHP, Rust, Dart, JavaScript, test, maupun dokumen `docs/`.
- [ ] Pastikan `.env` terdaftar di `.gitignore` pada `backend-laravel/`, `engine-rust/`, dan `mobile-flutter/` (serta root jika memakai Git root).
- [ ] Cocokkan seluruh key environment yang dipakai kode (`env()`, `config()`, `std::env::var()`) dengan daftar resmi pada [`docs/ENV_SPEC.md`](../../../docs/ENV_SPEC.md).
- [ ] Pastikan tidak ada logging yang mencetak `Authorization` header, raw JWT token, atau password plaintext.

## 2. Audit Autentikasi & RBAC (`admin`, `petugas`, `pengurus_pondok`)
- [ ] **Web Laravel**: Pastikan setiap route admin dilindungi middleware `auth` + `role:admin` dan tidak dapat diakses oleh `pengurus_pondok` maupun `petugas`.
- [ ] **Modul Pondok**: Pastikan `pengurus_pondok` hanya bisa mengelola `pondok_permissions` untuk siswa dengan `is_pondok = true` dan tidak bisa memodifikasi master kelas, flag `is_suspended`, atau `attendance_settings`.
- [ ] **API Mobile & Sidecar Rust**:
  - Pastikan `engine-rust` memverifikasi signature `HS256`, `exp`, `iss`, `aud`, dan klaim `role` (`petugas` / `admin` saja; tolak `pengurus_pondok` dengan `403`).
  - Pastikan user dengan `is_active = false` ditolak saat login (`POST /api/v1/auth/login`) dan tidak mendapat JWT baru.
  - Pastikan token JWT di `mobile-flutter` disimpan di `flutter_secure_storage`, bukan `SharedPreferences` atau SQLite plaintext.

## 3. Audit Validasi Input & Sanitasi Query
- [ ] **Laravel**: Pastikan seluruh endpoint/form menggunakan `FormRequest` (`$request->validated()`), tidak memakai `$request->all()` untuk mass-assignment, dan tidak ada SQL mentah terinterpolasi variabel user.
- [ ] **Rust**: Pastikan payload JSON divalidasi (panjang string, UUID v4 valid, `MAX_BATCH_SIZE` dibatasi) dan seluruh query `SQLx` memakai parameter binding (`.bind(...)` / macro `sqlx::query!`), bebas konkatenasi string SQL.

## 4. Audit Proteksi Duplicate Scan, Race Condition & Skorsing
- [ ] **Database Lock**: Verifikasi tabel `attendances` di MariaDB tetap mempertahankan `UNIQUE KEY uq_attendances_student_date (student_id, attendance_date)` dan `UNIQUE KEY uq_attendances_client_scan_uuid (client_scan_uuid)`.
- [ ] **Scan Ganda & Concurrency**: Uji atau telusuri jalur kode `POST /api/v1/scan` apabila dua request paralel untuk siswa yang sama masuk bersamaan — pastikan satu berhasil (`200`) dan request kedua dengan UUID berbeda ditangani rapi menjadi `409 DENIED_ALREADY_SCANNED` (bukan `500 Internal Server Error` atau 2 baris duplikat).
- [ ] **Idempotency Retry**: Pastikan pengiriman ulang `client_scan_uuid` yang sama pada `/api/v1/scan` mengembalikan `200 OK` (`idempotent_replay: true`) dan pada `/api/v1/scan/batch` menghasilkan `"duplicate_ignored"`.
- [ ] **Skorsing & Nonaktif**: Pastikan siswa dengan `is_suspended = true` selalu ditolak (`403 DENIED_SUSPENDED` / `"denied_suspended"`) baik di scan online, batch sync offline, maupun validasi lokal Flutter.
- [ ] **Auto-Alpa Idempotent**: Pastikan command `Auto-Alpa` hanya mengisi `alpa` bagi siswa `is_active = true` yang belum memiliki record pada tanggal itu, tanpa menimpa status `hadir`, `telat`, `sakit`, atau `izin`.

## 5. Audit Anti-Panic & Kebocoran Stack Trace
- [ ] **Rust**: Jalankan pencarian pada `engine-rust/src/` untuk memastikan tidak ada `.unwrap()` atau `.expect()` di handler/middleware/repository runtime.
- [ ] **Error Response**: Pastikan response `4xx`/`5xx` dari Laravel (ketika `APP_DEBUG=false`) dan Rust hanya mengembalikan struktur JSON standar `{ success, code, message, data }` tanpa stack trace, path direktori server, atau pesan error MariaDB mentah.

## 6. Eksekusi Tes Layanan Terkait
Jalankan verifikasi nyata setelah audit:
- `backend-laravel/`: `php artisan test`
- `engine-rust/`: `cargo check` dan `cargo test`
- `mobile-flutter/` (jika ada): `flutter analyze` dan `flutter test`
