# Scope Guard Rules — Penjaga Cakupan MVP & Isolasi Layanan

Aturan ini menjaga agar pengembangan proyek tetap fokus pada kebutuhan inti sekolah & pondok sesuai `docs/PRD.md` serta mencegah kerusakan lintas layanan.

## 1. Kepatuhan Ketat terhadap Scope MVP (`docs/PRD.md`)
Agen dan pengembang **DILARANG** merancang, menambahkan tabel, membuat endpoint, atau menulis UI untuk fitur di luar cakupan `docs/PRD.md` kecuali ada instruksi tertulis eksplisit dari pengguna, termasuk namun tidak terbatas pada:
- Fitur pengiriman, pengumpulan, atau penilaian tugas siswa (*e-learning* / LMS).
- Fitur pembayaran SPP, uang makan pondok, tabungan santri, atau modul keuangan lainnya.
- Integrasi WhatsApp gateway / SMS blast / notifikasi pihak ketiga berbayar.
- Fitur absensi mandiri siswa berbasis GPS, *geofencing*, atau swafoto siswa (karena santri pondok tidak membawa HP).
- Modul pengenalan wajah (*face recognition*) atau absensi sidik jari.

## 2. Batas Kewenangan & Larangan Ubah Lintas Layanan Tanpa Izin
- **Isolasi Tugas**: Jangan memodifikasi file di layanan lain (`backend-laravel/`, `engine-rust/`, `mobile-flutter/`) apabila permintaan tugas hanya ditujukan untuk satu layanan spesifik, **kecuali**:
  - Perubahan kontrak API yang memang mengharuskan sinkronisasi sesuai `.agents/skills/api-sync/SKILL.md` dan telah disetujui pengguna; atau
  - Pengguna secara eksplisit meminta perubahan lintas layanan.
- **Kewenangan Skema Database**:
  - Hanya `backend-laravel/database/migrations/` yang berhak mendefinisikan atau mengubah tabel/kolom/index MariaDB.
  - `engine-rust/` dan `mobile-flutter/` dilarang membuat migrasi tabel MariaDB atau menjalankan statement `ALTER` / `CREATE` / `DROP` terhadap database `db_absensi_qr`.
- **Single Source of Truth**:
  - Perubahan pada kontrak API wajib dimulai dari `docs/API_CONTRACT.md` sebelum mengubah struct Rust, controller Laravel, atau model Flutter.
  - Perubahan skema database wajib dicatat di `docs/ERD.md` bersamaan dengan file migrasi Laravel.

## 3. Kewajiban Verifikasi Sebelum Mengakhiri Tugas
Setiap kali melakukan perubahan kode pada salah satu layanan, agen WAJIB menjalankan perintah verifikasi layanan terkait (tidak boleh mengklaim lulus tanpa menjalankan):
- **Perubahan di `backend-laravel/`**:
  - Jalankan `php artisan test` (atau test suite relevan yang mencakup fitur yang diubah) dan pastikan seluruh tes lulus.
  - Jika menyentuh migrasi/skema, verifikasi migrasi berjalan bersih (`php artisan migrate:fresh --seed` pada environment pengujian/lokal non-produksi).
- **Perubahan di `engine-rust/`**:
  - Jalankan `cargo check` dan `cargo test` di dalam direktori `engine-rust/` hingga bebas error kompilasi dan warning kritis.
- **Perubahan di `mobile-flutter/`** (pada tahap berikutnya):
  - Jalankan `flutter analyze` dan `flutter test` di dalam direktori `mobile-flutter/`.
- **Audit Akhir**: Sebelum melaporkan selesai pada fitur baru atau perubahan API/auth/RBAC, jalankan pemeriksaan sesuai checklist `.agents/skills/security-audit/SKILL.md`.
