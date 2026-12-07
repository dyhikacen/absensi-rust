# GEMINI.md — Konstitusi Utama Proyek Absensi QR Sekolah & Pondok

Proyek ini adalah sistem absensi sekolah berbasis QR Code dengan arsitektur **Sidecar Monorepo** yang dirancang khusus untuk lingkungan sekolah terpadu dengan sebagian siswa berstatus **santri pondok pesantren** (tidak diperbolehkan membawa ponsel pribadi ke sekolah) dan kondisi koneksi internet yang terkadang tidak stabil.

## 1. Peta Struktur Folder Monorepo

- `backend-laravel/` — Web Admin, Dashboard Kepala Sekolah (grafik Chart.js siswa paling sering terlambat/jarang hadir), Manajemen Kelas & Siswa, RBAC (`admin`, `petugas`, `pengurus_pondok`), Input & Approval Izin/Sakit santri pondok oleh `pengurus_pondok`, Cron Job Auto-Alpa pada jam pulang sekolah, serta API Login JWT & Cache Siswa Offline (PHP 8.4+ / Laravel).
- `engine-rust/` — Service pendamping (*Sidecar*) berkonkurensi tinggi menggunakan Rust + Axum + SQLx yang berjalan pada `127.0.0.1:3000`. Khusus menangani endpoint validasi QR `POST /api/v1/scan`, sinkronisasi batch offline idempotent `POST /api/v1/scan/batch`, dan pengecekan kesehatan `GET /api/v1/health`.
- `mobile-flutter/` — Aplikasi Android khusus Petugas Piket/OSIS untuk pemindaian kartu QR pelajar beruntun dengan antrean penyimpanan lokal *offline-first* (dikerjakan pada tahap berikutnya setelah backend & engine siap).
- `docs/` — Dokumen spesifikasi teknis proyek (*Single Source of Truth*).
- `.agents/rules/` (diakses juga melalui symlink `.agent/rules/`) — Aturan pagar pembatas keamanan, batasan scope, dan standar kode wajib per layanan.
- `.agents/skills/` (diakses juga melalui symlink `.agent/skills/`) — Prosedur kerja (*SOP*) terstandar untuk sinkronisasi kontrak API dan audit keamanan.

## 2. Aturan Mutlak Lintas Layanan

1. **Single Source of Truth Database**: Seluruh pembuatan dan perubahan struktur tabel MariaDB (`db_absensi_qr`) WAJIB dilakukan melalui file migrasi di `backend-laravel/database/migrations/` dan dicatat secara lengkap di `docs/ERD.md`. `engine-rust` dilarang keras melakukan DDL atau mengubah skema tabel.
2. **Sinkronisasi Kontrak API**: Setiap penambahan, penghapusan, atau perubahan struktur JSON request/response maupun status code endpoint WAJIB memperbarui `docs/API_CONTRACT.md` terlebih dahulu dengan mengikuti SOP pada `.agents/skills/api-sync/SKILL.md`.
3. **Larangan Hardcode Rahasia**: Kredensial database, `APP_KEY`, `JWT_SECRET`, serta token atau konfigurasi sensitif lainnya dilarang keras ditulis langsung di dalam kode sumber atau dokumentasi. Seluruh variabel lingkungan wajib merujuk pada `docs/ENV_SPEC.md`.
4. **Kepatuhan Scope MVP**: Dilarang menambahkan fitur di luar cakupan `docs/PRD.md` (seperti pengumpulan tugas, pembayaran SPP/keuangan pondok, notifikasi WhatsApp gateway berbayar, atau absensi GPS mandiri siswa) tanpa instruksi eksplisit dari pemilik proyek.
5. **Verifikasi Wajib Pasca Perubahan**: Setiap perubahan kode wajib diverifikasi sebelum selesai (`php artisan test` untuk `backend-laravel`, `cargo check` / `cargo test` untuk `engine-rust`, serta `flutter analyze` / `flutter test` untuk `mobile-flutter` saat sudah tersedia) serta diaudit menggunakan `.agents/skills/security-audit/SKILL.md`.
6. **Konsistensi Visual Minimalis**: Seluruh antarmuka web Laravel dan aplikasi mobile Flutter wajib mematuhi panduan desain flat, klasik, monokrom, dan mobile-first pada `docs/DESIGN.md`.

## 3. Referensi Dokumen Utama (*Single Source of Truth*)

- Perencanaan Produk, Peran Pengguna & Alur Pondok: [`docs/PRD.md`](docs/PRD.md)
- Arsitektur Sidecar, Pembagian Tugas & Routing Nginx: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- Skema Database MariaDB & Relasi 6 Tabel Inti: [`docs/ERD.md`](docs/ERD.md)
- Spesifikasi JSON Request/Response API & JWT: [`docs/API_CONTRACT.md`](docs/API_CONTRACT.md)
- Panduan UI/UX Minimalis Monokrom & Mobile-First: [`docs/DESIGN.md`](docs/DESIGN.md)
- Daftar Variabel Environment Laravel & Rust: [`docs/ENV_SPEC.md`](docs/ENV_SPEC.md)

## 4. Referensi Aturan & Prosedur Kerja (`.agents/`)

- Keamanan Lintas Layanan: [`.agents/rules/security.md`](.agents/rules/security.md)
- Penjaga Cakupan & Isolasi Layanan: [`.agents/rules/scope-guard.md`](.agents/rules/scope-guard.md)
- Standar Kode Laravel: [`.agents/rules/laravel-rules.md`](.agents/rules/laravel-rules.md)
- Standar Kode Rust Engine: [`.agents/rules/rust-rules.md`](.agents/rules/rust-rules.md)
- Standar Kode Mobile Flutter: [`.agents/rules/flutter-rules.md`](.agents/rules/flutter-rules.md)
- SOP Sinkronisasi Kontrak API: [`.agents/skills/api-sync/SKILL.md`](.agents/skills/api-sync/SKILL.md)
- SOP Audit Keamanan Pasca Fitur: [`.agents/skills/security-audit/SKILL.md`](.agents/skills/security-audit/SKILL.md)
