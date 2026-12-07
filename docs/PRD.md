# Product Requirements Document (PRD) — Sistem Absensi QR Sekolah & Pondok (MVP)

## 1. Latar Belakang & Konteks Lapangan
Sistem ini dibangun untuk mengelola pencatatan kehadiran siswa pada sekolah terpadu yang memiliki dua kelompok peserta didik:
1. **Siswa Reguler** (pulang-pergi setiap hari).
2. **Santri Pondok Pesantren** (tinggal di asrama pondok dan **dilarang membawa ponsel pribadi** ke lingkungan sekolah).

Selain keterbatasan kepemilikan ponsel pada santri, area gerbang sekolah dan lingkungan pondok memiliki **koneksi internet yang tidak selalu stabil**. Oleh karena itu, sistem dirancang bukan sebagai aplikasi absensi mandiri di HP siswa, melainkan berpusat pada:
- **Pemindaian kartu pelajar ber-QR oleh Petugas Piket / OSIS** dengan dukungan mode **offline-first**.
- **Pencatatan & persetujuan izin/sakit santri pondok oleh Pengurus Pondok** melalui portal web.
- **Evaluasi kedisiplinan harian** melalui dashboard analitik Kepala Sekolah.

---

## 2. Peran Pengguna (*Roles*)

| Role (`users.role`) | Aktor Lapangan | Platform Utama | Tanggung Jawab & Hak Akses |
| :--- | :--- | :--- | :--- |
| **`admin`** | Admin Tata Usaha / Kepala Sekolah | Web Laravel (+ akses API opsional) | Mengelola master data kelas & siswa (reguler & santri pondok), menandai status skorsing (`is_suspended`), mengelola akun pengguna (`admin`, `petugas`, `pengurus_pondok`), mengatur jam operasional sekolah (`attendance_settings`), memantau dashboard analitik Chart.js, serta melakukan penyesuaian manual data kehadiran jika diperlukan. |
| **`petugas`** | Petugas Piket Guru / OSIS | Aplikasi Mobile Android (`mobile-flutter`) | Login menggunakan akun petugas, mengunduh cache siswa aktif untuk kesiapan offline, memindai kartu QR siswa secara beruntun di gerbang sekolah, menerima umpan balik visual & audio langsung (Hadir / Telat / Ditolak), dan menyinkronkan antrean scan offline. |
| **`pengurus_pondok`** | Pengurus Asrama / Ustadz Pondok | Web Laravel (`/pondok/*`) | Mengakses portal web khusus pengurus pondok untuk menginput, melihat, dan menyetujui pengajuan izin `sakit` atau `izin` bagi siswa berstatus santri pondok (`student_type = 'pondok'`) pada tanggal tertentu. Tidak memiliki akses ke menu admin master data atau status skorsing. |

---

## 3. Fitur Inti (*In-Scope MVP*)

### A. Manajemen Master Data & Operasional (`backend-laravel` — `admin`)
1. **Manajemen Kelas (`classes`)**: Tambah, ubah, daftar kelas (`name`, `grade_level`).
2. **Manajemen Siswa & Kartu QR (`students`)**:
   - CRUD siswa mencakup `nis`, `full_name`, `class_id`, `student_type` (`reguler` / `pondok`), status aktif `is_active`, dan status skorsing `is_suspended` + `suspension_reason`.
   - Pembuatan `qr_token` unik per siswa serta tampilan/cetak kartu QR sederhana siap tempel/cetak.
3. **Manajemen Akun Pengguna (`users`)**: Tambah, edit, nonaktifkan akun untuk role `admin`, `petugas`, dan `pengurus_pondok`.
4. **Pengaturan Jam & Hari Sekolah (`attendance_settings`)**: Menentukan `check_in_start`, `late_threshold_time`, `auto_alpa_time`, dan status hari aktif `is_school_day`.

### B. Pemindaian Kartu QR High-Concurrency (`engine-rust` + `mobile-flutter` — `petugas`)
1. **Scan Cepat Beruntun**: Satu perangkat petugas dapat memindai ratusan kartu QR siswa secara beruntun dengan respons cepat.
2. **Aturan Validasi Real-Time (`POST /api/v1/scan`)**:
   - Siswa tidak aktif (`is_active = false`) -> ditolak (`403 DENIED_INACTIVE_STUDENT`).
   - Siswa dalam status skorsing (`is_suspended = true`) -> **ditolak masuk** (`403 DENIED_SUSPENDED`) disertai alasan skorsing agar petugas gerbang segera menangani.
   - Siswa sudah tercatat di tanggal tersebut (baik sudah scan maupun sudah berstatus `izin`/`sakit` pondok) dengan `client_scan_uuid` berbeda -> **ditolak scan ganda** (`409 DENIED_ALREADY_SCANNED`).
   - Scan valid sebelum atau tepat pada `late_threshold_time` -> tercatat `hadir` (`200 SCAN_ALLOWED_HADIR`).
   - Scan valid melewati `late_threshold_time` -> tercatat `telat` (`200 SCAN_ALLOWED_TELAT`) dengan peringatan visual kuning di layar petugas.
3. **Offline-First & Batch Sync (`GET /api/v1/students/offline-cache` & `POST /api/v1/scan/batch`)**:
   - Aplikasi petugas mengunduh daftar siswa aktif beserta status `is_suspended` dan jadwal `late_threshold_time` ke penyimpanan lokal.
   - Saat koneksi terputus, validasi tetap berjalan secara lokal dan scan tersimpan ke antrean lokal dengan `client_scan_uuid` unik serta timestamp asli `scanned_at`.
   - Saat koneksi kembali, antrean dikirim massal secara **idempotent** ke `POST /api/v1/scan/batch` tanpa menciptakan data ganda bila terjadi retry jaringan.

### C. Izin & Sakit Santri Pondok (`backend-laravel` — `pengurus_pondok`)
1. Pengurus pondok dapat mencari santri (hanya yang berstatus `student_type = 'pondok'`) dan mencatat pengajuan `sakit` atau `izin` beserta rentang tanggal (`start_date`–`end_date`) dan keterangan.
2. Pengajuan yang berstatus `approved` otomatis menuliskan/menyinkronkan baris ke tabel `attendances` (`status = 'sakit' | 'izin'`, `source = 'pondok_web'`) pada tanggal-tanggal dalam rentang tersebut, sehingga santri tidak dihitung `alpa` dan tetap aman dari duplikasi scan.

### D. Auto-Alpa Otomatis pada Jam Pulang (`backend-laravel` Scheduler)
1. Tugas terjadwal (*Laravel Scheduler / Cron Job*) berjalan ketika `is_school_day = true` setelah melewati `auto_alpa_time`.
2. Seluruh siswa aktif (`is_active = true`) yang **belum memiliki record kehadiran** pada tanggal hari itu secara otomatis ditandai `alpa` (`source = 'cron_auto_alpa'`).
3. Proses bersifat *idempotent*: siswa yang sudah berstatus `hadir`, `telat`, `sakit`, atau `izin` tidak pernah tertimpa.

### E. Dashboard Evaluasi Kepala Sekolah (`backend-laravel` — `admin`)
1. Ringkasan statistik kehadiran harian & rentang tanggal (jumlah & persentase Hadir, Telat, Sakit, Izin, Alpa).
2. Grafik interaktif berbasis **Chart.js** dengan desain monokrom bersih:
   - Grafik tren keterlambatan & ketidakhadiran per periode/kelas.
   - Daftar & grafik peringkat siswa yang **paling sering terlambat** (*top late students*) dan **paling jarang hadir / sering alpa** (*top absent students*) untuk tindak lanjut pembinaan.
3. Filter berdasarkan rentang tanggal, kelas, dan kategori siswa (Semua / Reguler / Santri Pondok).

---

## 4. Out of Scope (Dilarang Dibuat di MVP)
Fitur-fitur berikut secara tegas berada di luar cakupan MVP dan **dilarang** dibuat tanpa persetujuan eksplisit:
- Pengumpulan tugas, materi pembelajaran, nilai rapor, atau fitur LMS lainnya.
- Pembayaran SPP, uang syahriah pondok, tabungan santri, atau sistem keuangan.
- Pengiriman notifikasi WhatsApp gateway / SMS berbayar ke orang tua.
- Absensi berbasis GPS / geofencing / swafoto mandiri oleh siswa.
- Biometrik wajah (*face recognition*), sidik jari, atau integrasi mesin fingerprint eksternal.
- Portal login terpisah untuk siswa atau wali murid.
