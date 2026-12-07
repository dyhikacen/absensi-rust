---
name: api-sync
description: SOP langkah demi langkah untuk menyinkronkan setiap perubahan endpoint, struktur JSON request/response, HTTP status code, atau klaim JWT di seluruh monorepo (docs/API_CONTRACT.md, engine-rust, backend-laravel, dan mobile-flutter). Gunakan setiap kali membuat, mengubah, atau menghapus API.
---

# SOP Sinkronisasi Kontrak API (`api-sync`)

Prosedur ini WAJIB dijalankan berurutan setiap kali ada perubahan pada URL endpoint, method HTTP, struktur JSON request/response, format error, atau struktur klaim JWT antar layanan.

## Langkah 1 — Perbarui `docs/API_CONTRACT.md` (*Single Source of Truth*)
1. Buka dan baca [`docs/API_CONTRACT.md`](../../../docs/API_CONTRACT.md) terlebih dahulu.
2. Pastikan perubahan yang diminta masih sesuai dengan ruang lingkup MVP di [`docs/PRD.md`](../../../docs/PRD.md).
3. Jika perubahan melibatkan kolom/tabel baru di database, perbarui migrasi di `backend-laravel/database/migrations/` dan [`docs/ERD.md`](../../../docs/ERD.md) terlebih dahulu.
4. Perbarui `docs/API_CONTRACT.md` secara eksplisit mencakup:
   - Method & path endpoint (termasuk rute Nginx di `docs/ARCHITECTURE.md` bila endpoint baru ditambahkan).
   - Header wajib dan role JWT yang diizinkan.
   - Contoh payload JSON request beserta tipe data dan validasi (*required/nullable/enum/max*).
   - Contoh payload JSON response sukses dan seluruh kasus error (`400`, `401`, `403`, `404`, `409`, `422`, `500`, `503`) lengkap dengan `code` standar.
   - Catatan perilaku idempotency (bila menyentuh `client_scan_uuid` atau batch sync).

## Langkah 2 — Sesuaikan DTO & Handler di `engine-rust/`
*(Lewati hanya jika endpoint murni ditangani `backend-laravel` dan tidak mengubah klaim JWT yang dipakai `engine-rust`.)*
1. Periksa struct `serde` request & response pada `engine-rust/src/` agar nama field (`snake_case`), tipe data (`Option<T>`, `bool`, `String`, `i64`/`u64`), dan format tanggal ISO 8601 sama persis dengan `docs/API_CONTRACT.md`.
2. Jika struktur klaim JWT berubah (`sub`, `role`, `iss`, `aud`, `exp`), perbarui struct `Claims` dan logika verifikasi di middleware auth Rust.
3. Pastikan tidak ada `.unwrap()` atau `.expect()` baru pada jalur request handler.
4. Jalankan verifikasi Rust:
   ```powershell
   cargo check
   cargo test
   ```

## Langkah 3 — Sesuaikan Controller, FormRequest & Resource di `backend-laravel/`
1. Perbarui `FormRequest` di `backend-laravel/app/Http/Requests/` agar aturan validasi cocok dengan spesifikasi input di `docs/API_CONTRACT.md`.
2. Perbarui `Controller` / `Service` / `JsonResource` yang menerbitkan JWT (`POST /api/v1/auth/login`), menyediakan `GET /api/v1/students/offline-cache`, atau memformat error JSON API di `backend-laravel/`.
3. Pastikan format klaim JWT (`HS256`, `iss`, `aud`, `sub`, `role`, `exp`) yang diterbitkan Laravel tetap 100% kompatibel dengan verifikator `engine-rust`.
4. Jalankan test Laravel:
   ```powershell
   php artisan test
   ```

## Langkah 4 — Sesuaikan Model & Client di `mobile-flutter/`
*(Jika folder `mobile-flutter/` sudah dibuat; jika belum, catat perubahan pada `docs/API_CONTRACT.md` sebagai acuan tahap berikutnya.)*
1. Perbarui model DTO Dart (`fromJson` / `toJson`), enum status scan, dan repository HTTP di `mobile-flutter/` agar cocok 1:1 dengan `docs/API_CONTRACT.md`.
2. Pastikan logika penyimpanan cache lokal (`students_cache`) dan pembersihan antrean offline (`pending_scans` berdasarkan status per `client_scan_uuid`) tetap aman terhadap perubahan field response.
3. Jalankan verifikasi Flutter:
   ```powershell
   flutter analyze
   flutter test
   ```

## Langkah 5 — Verifikasi Silang Akhir
- Cocokkan sekali lagi contoh JSON di `docs/API_CONTRACT.md` dengan hasil output test aktual dari Laravel dan Rust.
- Pastikan tidak ada perubahan skema yang tertinggal di `docs/ERD.md` atau routing Nginx di `docs/ARCHITECTURE.md`.
