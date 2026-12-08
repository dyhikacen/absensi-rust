# Entity Relationship Diagram (ERD) — Database `db_absensi_qr`

Database menggunakan **MariaDB** dengan engine `InnoDB`, charset `utf8mb4`, dan collation `utf8mb4_unicode_ci`. Seluruh definisi dan perubahan skema tabel WAJIB dilakukan melalui migrasi di `backend-laravel/database/migrations/`.

## 1. Diagram Relasi Antar Tabel

```mermaid
erDiagram
    users ||--o{ attendances : "verifies (verified_by)"
    users ||--o{ pondok_permissions : "submits (submitted_by)"
    classes ||--o{ students : "contains (class_id)"
    students ||--o{ attendances : "has (student_id)"
    students ||--o{ pondok_permissions : "requests (student_id)"

    users {
        bigint id PK
        varchar name
        varchar email UK
        timestamp email_verified_at
        varchar password
        enum role
        boolean is_active
        varchar remember_token
        timestamp created_at
        timestamp updated_at
    }

    classes {
        bigint id PK
        varchar name UK
        tinyint grade_level
        timestamp created_at
        timestamp updated_at
    }

    students {
        bigint id PK
        bigint class_id FK
        varchar nis UK
        varchar qr_token UK
        varchar parent_pin
        varchar full_name
        date birth_date
        enum student_type
        boolean is_suspended
        varchar suspension_reason
        boolean is_active
        timestamp created_at
        timestamp updated_at
    }

    attendance_settings {
        bigint id PK
        time check_in_start
        time late_threshold_time
        time auto_alpa_time
        boolean is_school_day
        timestamp updated_at
    }

    attendances {
        bigint id PK
        bigint student_id FK
        date attendance_date
        time check_in_time
        enum status
        enum source
        bigint verified_by FK
        varchar notes
        varchar client_scan_uuid UK
        timestamp created_at
        timestamp updated_at
    }

    pondok_permissions {
        bigint id PK
        bigint student_id FK
        bigint submitted_by FK
        enum type
        date start_date
        date end_date
        text reason
        enum status
        timestamp created_at
        timestamp updated_at
    }
```

---

## 2. Spesifikasi Lengkap 6 Tabel Inti

### 2.1 Tabel `users`
Menyimpan akun pengguna seluruh peran (`admin`, `petugas`, `pengurus_pondok`). Tabel bawaan Laravel (`0001_01_01_000000_create_users_table.php`) diperluas melalui migrasi `2026_12_07_000001_add_role_and_is_active_to_users_table.php`.

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik pengguna |
| `name` | `VARCHAR(255)` | NO | - | - | Nama lengkap pengguna |
| `email` | `VARCHAR(255)` | NO | - | `UNIQUE` | Email login web & API mobile |
| `email_verified_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu verifikasi email |
| `password` | `VARCHAR(255)` | NO | - | - | Hash password (`bcrypt` / `argon2id`) |
| `role` | `ENUM('admin','petugas','pengurus_pondok')` | NO | `'petugas'` | `INDEX` | Peran RBAC pengguna |
| `is_active` | `TINYINT(1)` | NO | `1` | `INDEX` | `0` = akun dinonaktifkan (ditolak saat login) |
| `remember_token` | `VARCHAR(100)` | YES | `NULL` | - | Token remember-me session web |
| `created_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembuatan baris |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan terakhir |

---

### 2.2 Tabel `classes`
Menyimpan data master rombongan belajar / kelas sekolah (Model: `App\Models\SchoolClass`).

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik kelas |
| `name` | `VARCHAR(50)` | NO | - | `UNIQUE` (`uq_classes_name`) | Nama kelas, misal `X-A`, `XI-IPA-1` |
| `grade_level` | `TINYINT UNSIGNED` | NO | - | `INDEX` (`idx_classes_grade_level`) | Tingkat kelas numerik, misal `10`, `11`, `12` |
| `created_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembuatan baris |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan terakhir |

---

### 2.3 Tabel `students`
Menyimpan data siswa reguler maupun santri pondok beserta token QR dan status skorsing (Model: `App\Models\Student`).

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik siswa |
| `class_id` | `BIGINT UNSIGNED` | NO | - | `FOREIGN KEY` (`classes.id`) | `ON UPDATE CASCADE ON DELETE RESTRICT` |
| `nis` | `VARCHAR(30)` | NO | - | `UNIQUE` (`uq_students_nis`), composite `INDEX` (`idx_students_nis_parent_pin`) | Nomor Induk Siswa |
| `qr_token` | `VARCHAR(64)` | NO | - | `UNIQUE` (`uq_students_qr_token`) | Payload unik pada kartu QR siswa (bukan ID urut) |
| `parent_pin` | `VARCHAR(6)` | YES | `NULL` | composite `INDEX` (`idx_students_nis_parent_pin`) | PIN override kustom 6 digit dari admin (`NULL` = otomatis memakai `birth_date` format `DDMMYY`) |
| `full_name` | `VARCHAR(150)` | NO | - | - | Nama lengkap siswa |
| `birth_date` | `DATE` | YES | `NULL` | - | Tanggal lahir siswa (dasar kredensial default Portal Orang Tua format `DDMMYY`) |
| `student_type` | `ENUM('reguler','pondok')` | NO | `'reguler'` | `INDEX` (`idx_students_type`) | Kategori siswa reguler atau santri pondok |
| `is_suspended` | `TINYINT(1)` | NO | `0` | `INDEX` (`idx_students_is_suspended`) | `1` jika siswa sedang diskors (`DENIED_SUSPENDED` saat scan) |
| `suspension_reason` | `VARCHAR(255)` | YES | `NULL` | - | Alasan skorsing yang ditampilkan ke petugas piket |
| `is_active` | `TINYINT(1)` | NO | `1` | `INDEX` (`idx_students_is_active`) | `0` jika lulus/pindah/keluar (tidak masuk cache offline & tidak kena Auto-Alpa) |
| `created_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembuatan baris |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan terakhir |

---

### 2.4 Tabel `attendance_settings`
Menyimpan konfigurasi jam operasional sekolah dan penanda hari sekolah aktif (Model: `App\Models\AttendanceSetting`, tanpa kolom `created_at`).

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID pengaturan (baris aktif default `id = 1`) |
| `check_in_start` | `TIME` | NO | `'06:00:00'` | - | Jam mulai gerbang menerima scan QR |
| `late_threshold_time` | `TIME` | NO | `'07:00:00'` | - | Batas masuk; scan > jam ini berstatus `telat` |
| `auto_alpa_time` | `TIME` | NO | `'14:00:00'` | - | Jam pulang saat Scheduler Laravel menandai siswa tanpa record sebagai `alpa` |
| `is_school_day` | `TINYINT(1)` | NO | `1` | - | `1` = hari sekolah aktif, `0` = libur (Auto-Alpa tidak berjalan) |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan pengaturan terakhir |

---

### 2.5 Tabel `attendances`
Tabel inti transaksi kehadiran harian siswa (Model: `App\Models\Attendance`). Dilindungi oleh **dual unique constraint** untuk mencegah scan ganda akibat *race condition* maupun duplikasi batch sync offline.

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik catatan kehadiran |
| `student_id` | `BIGINT UNSIGNED` | NO | - | `FOREIGN KEY` (`students.id`) | `ON UPDATE CASCADE ON DELETE CASCADE` |
| `attendance_date` | `DATE` | NO | - | `INDEX`, part of `UNIQUE` | Tanggal kehadiran (`YYYY-MM-DD`) sesuai zona waktu aplikasi (`APP_TIMEZONE`) |
| `check_in_time` | `TIME` | YES | `NULL` | - | Jam masuk/scan aktual (`HH:MM:SS`, `NULL` jika `izin`/`sakit` pondok atau `alpa`) |
| `status` | `ENUM('hadir','telat','izin','sakit','alpa')` | NO | - | `INDEX` (`idx_attendances_status`) | Status kehadiran final hari tersebut |
| `source` | `ENUM('rust_scan','rust_offline_sync','pondok_web','cron_auto_alpa')` | NO | - | - | Sumber pencatatan data |
| `verified_by` | `BIGINT UNSIGNED` | YES | `NULL` | `FOREIGN KEY` (`users.id`) | `ON UPDATE CASCADE ON DELETE SET NULL` — Petugas scan / Pengurus pondok / `NULL` untuk Auto-Alpa |
| `notes` | `VARCHAR(255)` | YES | `NULL` | - | Catatan tambahan (alasan izin/sakit pondok atau catatan lain) |
| `client_scan_uuid` | `VARCHAR(64)` | YES | `NULL` | `UNIQUE` (`uq_attendances_client_scan_uuid`) | UUID unik dari perangkat petugas untuk menjamin **idempotency** scan online retry & batch sync (`NULL` untuk non-QR) |
| `created_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembuatan baris |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan terakhir |

**Constraints & Composite Indexes Wajib pada `attendances`**:
- `UNIQUE KEY uq_attendances_student_date (student_id, attendance_date)` — Menjamin maksimal 1 baris kehadiran per siswa per hari meskipun terjadi *concurrent scan*.
- `UNIQUE KEY uq_attendances_client_scan_uuid (client_scan_uuid)` — Menjamin pengiriman ulang `client_scan_uuid` yang sama tidak pernah menyisipkan baris baru (di MariaDB, `UNIQUE` memperbolehkan banyak nilai `NULL`).
- `INDEX idx_attendances_date_status (attendance_date, status)` — Mengoptimalkan query ringkasan dashboard Kepala Sekolah dan proses pengecekan Auto-Alpa.

---

### 2.6 Tabel `pondok_permissions`
Menyimpan riwayat pengajuan dan status persetujuan `sakit` / `izin` santri pondok yang diinput oleh `pengurus_pondok` (Model: `App\Models\PondokPermission`).

| Kolom | Tipe Data MariaDB | Nullable | Default | Key / Index | Keterangan |
| :--- | :--- | :--- | :--- | :--- | :--- |
| `id` | `BIGINT UNSIGNED` | NO | `AUTO_INCREMENT` | `PRIMARY KEY` | ID unik izin pondok |
| `student_id` | `BIGINT UNSIGNED` | NO | - | `FOREIGN KEY` (`students.id`) | `ON UPDATE CASCADE ON DELETE CASCADE` (hanya untuk siswa `student_type = 'pondok'`) |
| `submitted_by` | `BIGINT UNSIGNED` | NO | - | `FOREIGN KEY` (`users.id`) | `ON UPDATE CASCADE ON DELETE RESTRICT` — User `pengurus_pondok` penginput |
| `type` | `ENUM('sakit','izin')` | NO | - | - | Jenis izin santri |
| `start_date` | `DATE` | NO | - | `INDEX` (`idx_pondok_permissions_date_range`) | Tanggal mulai berlaku izin |
| `end_date` | `DATE` | NO | - | `INDEX` (`idx_pondok_permissions_date_range`) | Tanggal akhir berlaku izin (`>= start_date`) |
| `reason` | `TEXT` | NO | - | - | Keterangan sakit atau keperluan izin pondok |
| `status` | `ENUM('approved','rejected')` | NO | `'approved'` | `INDEX` (`idx_pondok_permissions_status`) | Status persetujuan izin |
| `created_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembuatan baris |
| `updated_at` | `TIMESTAMP` | YES | `NULL` | - | Waktu pembaruan terakhir |

---

## 3. Catatan Tabel Infrastruktur Bawaan Laravel
Selain 6 tabel domain inti di atas, migrasi bawaan `backend-laravel` mempertahankan tabel infrastruktur framework berikut:
- `password_reset_tokens` (reset password web)
- `sessions` (penyimpanan session web Laravel untuk `admin` dan `pengurus_pondok`)
- `personal_access_tokens` (token akses Laravel Sanctum berrelasi polimorfik ke `students` untuk Portal Orang Tua)
- `cache` & `cache_locks` (cache aplikasi & lock scheduler `withoutOverlapping()`)
- `jobs`, `job_batches`, & `failed_jobs` (antrean internal Laravel jika digunakan)
