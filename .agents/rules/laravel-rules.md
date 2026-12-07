# Laravel Rules — Standar Pengembangan `backend-laravel/`

Seluruh pengembangan pada `backend-laravel/` (PHP 8.4+ / Laravel) wajib mengikuti standar arsitektur, keamanan, dan konvensi berikut.

## 1. Single Source of Truth Database & Migrasi
- **Semua** perubahan tabel, kolom, tipe data, foreign key, dan unique/composite index WAJIB dibuat melalui file migrasi baru di `backend-laravel/database/migrations/` (jangan mengedit migrasi lama yang sudah terjalankan di environment lain kecuali proyek belum rilis dan diminta eksplisit).
- Setiap perubahan migrasi WAJIB disinkronkan secara bersamaan ke dokumentasi `docs/ERD.md`.
- Gunakan engine MariaDB (`DB_CONNECTION=mariadb`) dan pertahankan constraint integritas:
  - `attendances`: wajib memiliki `UNIQUE (student_id, attendance_date)` dan `UNIQUE (client_scan_uuid)`.
  - Gunakan `restrictOnDelete()` pada `classes` -> `students` agar kelas yang memiliki siswa tidak terhapus tidak sengaja, serta `cascadeOnDelete()` pada `students` -> `attendances` dan `students` -> `pondok_permissions` sesuai `docs/ERD.md`; gunakan `is_active = false` untuk siswa lulus/keluar.

## 2. Validasi, Controller & Struktur Kode
- **FormRequest Wajib**: Seluruh validasi request web maupun API wajib ditempatkan pada class `App\Http\Requests\*` (dilarang menaruh rule validasi besar di dalam controller).
- **Controller Tipis**: Controller hanya menangani penerimaan request yang sudah tervalidasi, pemanggilan Action/Service layer bila logika bisnis kompleks (misal sinkronisasi approval izin pondok ke `attendances`), dan pengembalian View / JSON Response.
- **API Resource / DTO Konsisten**: Endpoint API (`/api/v1/auth/login`, `/api/v1/students/offline-cache`) wajib mengembalikan struktur JSON yang identik dengan `docs/API_CONTRACT.md` dan ditangani sebagai JSON murni (lihat konfigurasi `bootstrap/app.php`).
- **Eloquent & Query Builder Rapi**: Hindari query N+1 pada daftar siswa, izin pondok, dan dashboard Kepala Sekolah dengan memakai `with()` / `withCount()` atau agregasi Query Builder terindeks (`attendance_date`, `status`).

## 3. Autentikasi, RBAC & Middleware
- Pisahkan guard/alur dengan jelas:
  - **Web Session Auth**: untuk portal web `admin` dan `pengurus_pondok`.
  - **Stateless JWT (HS256)**: untuk `POST /api/v1/auth/login` dan `GET /api/v1/students/offline-cache` yang dikonsumsi aplikasi `mobile-flutter` oleh role `petugas` (atau `admin`).
- Gunakan middleware RBAC eksplisit (misal alias `role:admin`, `role:pengurus_pondok`, `role:admin,pengurus_pondok`) yang terdaftar di `bootstrap/app.php`:
  - `admin`: akses penuh manajemen kelas, siswa (termasuk flag `is_suspended`), akun pengguna, `attendance_settings`, dan dashboard analitik Kepala Sekolah.
  - `pengurus_pondok`: hanya dapat mengakses modul input & persetujuan `pondok_permissions` untuk siswa dengan `student_type = 'pondok'` (ditolak jika mencoba menginput izin untuk siswa `reguler` atau mengakses rute admin).
  - `petugas`: hanya diizinkan login ke API mobile; tidak memiliki akses ke halaman admin maupun approval pondok.

## 4. Logika Pondok & Cron Job Auto-Alpa (Laravel Scheduler)
- **Sinkronisasi Izin Pondok**: Saat `pengurus_pondok` membuat atau menyetujui `pondok_permissions` (`status = 'approved'`), sistem wajib membuat/memperbarui baris di tabel `attendances` untuk setiap tanggal pada rentang `start_date` s.d. `end_date` (hanya jika belum tercatat `hadir`/`telat`) dengan `status = type` (`sakit` atau `izin`), `source = 'pondok_web'`, dan `verified_by = auth()->id()`.
- **Auto-Alpa via Laravel Scheduler**:
  - Implementasikan Artisan command khusus (misal `app:mark-auto-alpa`) yang didaftarkan pada `routes/console.php` (Laravel 11–13 standard) berjalan periodik (misal tiap menit atau setiap 5 menit) dan mengeksekusi penandaan ketika `is_school_day = true` dan waktu sekolah (`APP_TIMEZONE`) telah melewati `auto_alpa_time`.
  - Command wajib **idempotent**: hanya memasukkan status `alpa` (`source = 'cron_auto_alpa'`, `verified_by = null`, `check_in_time = null`) untuk siswa dengan `is_active = true` yang **belum memiliki record** di tabel `attendances` pada `attendance_date` hari tersebut (gunakan `INSERT IGNORE` / `insertOrIgnore` untuk mencegah konflik jika ada scan telat yang masuk di detik yang sama).

## 5. UI Blade Minimalis & Testing
- Seluruh tampilan Blade untuk Web Admin, Pengurus Pondok, dan Dashboard Kepala Sekolah wajib mengikuti `docs/DESIGN.md` (monokrom flat, nol gradien, responsif mobile-first, tombol min tinggi `44px`, grafik Chart.js monokrom/minimalis dengan palet solid yang terkendali).
- Gunakan `php artisan test` untuk menguji setiap fitur penting: RBAC tiap role, validasi izin pondok (hanya santri `student_type = 'pondok'`), idempotency command Auto-Alpa, penerbitan JWT login, dan endpoint `offline-cache`.
