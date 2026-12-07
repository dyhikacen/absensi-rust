# API Contract Specification — Absensi QR Sekolah & Pondok (`v1`)

Dokumen ini merupakan **Single Source of Truth** seluruh antarmuka JSON API antara `backend-laravel`, `engine-rust`, dan `mobile-flutter`. Setiap perubahan kontrak wajib mengikuti SOP [`.agents/skills/api-sync/SKILL.md`](../.agents/skills/api-sync/SKILL.md).

---

## 1. Konvensi Umum, Header & JWT

### 1.1 Header Standar Request
- `Accept: application/json`
- `Content-Type: application/json` (untuk `POST`)
- `Authorization: Bearer <jwt_token>` (wajib pada seluruh endpoint terproteksi)

### 1.2 Format Envelope Response Standar
Seluruh endpoint mengembalikan struktur JSON terprediksi tanpa membocorkan stack trace atau detail SQL internal:
- **Endpoint Auth & Cache Laravel (`/api/v1/auth/*`, `/api/v1/students/*`)**:
```json
{
  "success": true,
  "code": "STRING_STATUS_CODE",
  "message": "Pesan informatif berbahasa Indonesia.",
  "data": {}
}
```
- **Endpoint Engine Rust (`/api/v1/scan`) & Error Sidecar (`4xx`/`5xx`)**:
```json
{
  "decision": "ALLOWED | DENIED",
  "reason_code": "STRING_REASON_CODE",
  "audio_cue": "success | warning | alert_red",
  "message": "Pesan informatif berbahasa Indonesia."
}
```
Pada kondisi error otorisasi/validasi atau penolakan scan (`DENIED_INVALID_QR`, `DENIED_SUSPENDED`, `DENIED_ALREADY_RECORDED`), `decision` bernilai `"DENIED"` dengan `reason_code` dan `audio_cue` terstandar tanpa membocorkan stack trace atau error SQL.

### 1.3 Spesifikasi JWT Lintas Layanan (`HS256`)
- **Penerbit**: `backend-laravel` pada `POST /api/v1/auth/login`.
- **Pemverifikasi**: `backend-laravel` (untuk `/api/v1/students/offline-cache`) dan `engine-rust` (untuk `/api/v1/scan*`).
- **Algoritma & Rahasia**: `HS256` dengan `JWT_SECRET` yang identik di kedua layanan.
- **Klaim Payload Wajib**:
```json
{
  "iss": "absensi-qr-auth",
  "aud": "absensi-qr-clients",
  "sub": "12",
  "role": "petugas",
  "name": "Ahmad Piket",
  "iat": 1765065600,
  "exp": 1765108800
}
```
- **Otorisasi Role Endpoint Mobile & Scan**: Hanya `role` bernilai `"petugas"` atau `"admin"` yang diizinkan. Role `"pengurus_pondok"` wajib ditolak (`403 Forbidden`).

---

## 2. Daftar Endpoint

| Method | Path | Layanan | Auth | Ringkasan |
| :--- | :--- | :--- | :--- | :--- |
| `POST` | `/api/v1/auth/login` | `backend-laravel` | Public | Autentikasi petugas mobile & terbitkan JWT |
| `GET` | `/api/v1/students/offline-cache` | `backend-laravel` | Bearer JWT (`petugas`/`admin`) | Unduh seluruh siswa aktif & jadwal untuk cache offline |
| `GET` | `/api/v1/health` | `engine-rust` | Public | Cek status kesiapan sidecar & koneksi MariaDB |
| `POST` | `/api/v1/scan` | `engine-rust` | Bearer JWT (`petugas`/`admin`) | Validasi & catat 1 scan kartu QR secara real-time |
| `POST` | `/api/v1/scan/batch` | `engine-rust` | Bearer JWT (`petugas`/`admin`) | Sinkronisasi massal antrean scan offline (idempotent) |

---

## 3. Detail Spesifikasi Endpoint

### 3.1 `POST /api/v1/auth/login` (`backend-laravel`)
Digunakan oleh aplikasi `mobile-flutter` untuk login petugas piket / OSIS atau admin.

**Request JSON**:
```json
{
  "email": "petugas1@sekolah.sch.id",
  "password": "password_rahasia_user",
  "device_name": "Redmi-Gerbang-Utama"
}
```
- `email`: `string`, required, format email valid.
- `password`: `string`, required, min 6 karakter.
- `device_name`: `string`, optional, max 100 karakter.

**Response `200 OK` (Berhasil)**:
```json
{
  "success": true,
  "code": "AUTH_LOGIN_SUCCESS",
  "message": "Login berhasil.",
  "data": {
    "token": "eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9...",
    "token_type": "Bearer",
    "expires_in": 86400,
    "expires_at": "2026-12-07T18:30:00+07:00",
    "user": {
      "id": 2,
      "name": "Petugas Piket Gerbang",
      "email": "piket@sekolah.sch.id",
      "role": "petugas"
    },
    "school_schedule": {
      "check_in_start": "06:00:00",
      "late_threshold_time": "07:00:00",
      "auto_alpa_time": "14:00:00",
      "is_school_day": true,
      "timezone": "Asia/Jakarta"
    }
  }
}
```

**Error Responses**:
- `401 Unauthorized` (`INVALID_CREDENTIALS`): Email atau password salah.
- `403 Forbidden` (`ACCOUNT_INACTIVE`): Akun dinonaktifkan (`is_active = false`).
- `403 Forbidden` (`ROLE_FORBIDDEN`): Role bukan `petugas` atau `admin` (misal `pengurus_pondok`).
- `422 Unprocessable Entity` (`VALIDATION_ERROR`): Field wajib tidak valid.

---

### 3.2 `GET /api/v1/students/offline-cache` (`backend-laravel`)
Mengunduh daftar seluruh siswa aktif (`students.is_active = true`) beserta status `is_suspended` dan jadwal terbaru agar aplikasi Flutter dapat melakukan validasi penuh saat internet mati.

**Headers**: `Authorization: Bearer <jwt_token>`  
**Query Parameters (Opsional)**:
- `updated_since` (ISO 8601 datetime, opsional) — bila tidak dikirim, mengembalikan snapshot penuh seluruh siswa aktif.

**Response `200 OK`**:
```json
{
  "success": true,
  "code": "OFFLINE_CACHE_READY",
  "message": "Data cache siswa berhasil diambil.",
  "data": {
    "generated_at": "2026-12-07T06:00:00+07:00",
    "school_schedule": {
      "check_in_start": "06:00:00",
      "late_threshold_time": "07:00:00",
      "auto_alpa_time": "14:00:00",
      "is_school_day": true,
      "timezone": "Asia/Jakarta"
    },
    "total": 2,
    "students": [
      {
        "id": 1,
        "nis": "2026001",
        "qr_token": "TEST_QR_PONDOK_01",
        "full_name": "Ahmad Fauzi",
        "class_name": "X-A",
        "student_type": "pondok",
        "is_suspended": false,
        "suspension_reason": null
      },
      {
        "id": 3,
        "nis": "2026003",
        "qr_token": "TEST_QR_SKORSING_03",
        "full_name": "Budi Santoso",
        "class_name": "XI-IPA-1",
        "student_type": "reguler",
        "is_suspended": true,
        "suspension_reason": "Masa skorsing 3 hari"
      }
    ]
  }
}
```

**Error Responses**:
- `401 Unauthorized` (`UNAUTHORIZED`): Token hilang, rusak, atau kedaluwarsa.
- `403 Forbidden` (`FORBIDDEN_ROLE`): Role tidak berhak mengunduh cache.

---

### 3.3 `GET /api/v1/health` (`engine-rust`)
Endpoint ringan untuk healthcheck Nginx, monitoring service, dan pengecekan konektivitas oleh aplikasi mobile. Melakukan query ping ringan (`SELECT 1`) ke pool SQLx MariaDB.

**Response `200 OK` (Sehat)**:
```json
{
  "status": "ok",
  "service": "engine-rust",
  "db_connected": true,
  "timestamp": "2026-12-07T06:15:00+07:00"
}
```

**Response `503 Service Unavailable` (Database Terputus)**:
```json
{
  "status": "degraded",
  "service": "engine-rust",
  "db_connected": false,
  "timestamp": "2026-12-07T06:15:00+07:00"
}
```

---

### 3.4 `POST /api/v1/scan` (`engine-rust`)
Mencatat dan memvalidasi 1 kali pemindaian kartu QR siswa secara real-time.

**Headers**: `Authorization: Bearer <jwt_token>`

**Request JSON**:
```json
{
  "qr_token": "TEST_QR_PONDOK_01",
  "client_scan_uuid": "550e8400-e29b-41d4-a716-446655440000",
  "scanned_at": "2026-12-07T06:45:12+07:00"
}
```
- `qr_token`: `string`, required (1–64 karakter).
- `client_scan_uuid`: `string`, optional/recommended UUID v4 valid (maks 64 karakter; wajib unik per transaksi scan bila dikirim).
- `scanned_at`: `string` ISO 8601 / RFC 3339, optional (bila `null` memakai waktu server saat ini dalam zona waktu sekolah `Asia/Jakarta` / `+07:00`).

#### Skenario Response `200 OK` — Allowed (`hadir`)
```json
{
  "decision": "ALLOWED",
  "reason_code": "ALLOWED_ON_TIME",
  "audio_cue": "success",
  "message": "Kehadiran tercatat: Tepat Waktu.",
  "attendance": {
    "id": 2,
    "attendance_date": "2026-12-07",
    "check_in_time": "06:45:12",
    "status": "hadir",
    "source": "rust_scan",
    "client_scan_uuid": "550e8400-e29b-41d4-a716-446655440000"
  },
  "student": {
    "id": 1,
    "nis": "2026001",
    "full_name": "Ahmad Fauzi",
    "class_name": "X-A",
    "student_type": "pondok"
  }
}
```

#### Skenario Response `200 OK` — Allowed (`telat`)
Dikembalikan apabila `check_in_time` melewati `attendance_settings.late_threshold_time`:
```json
{
  "decision": "ALLOWED",
  "reason_code": "ALLOWED_LATE",
  "audio_cue": "warning",
  "message": "Kehadiran tercatat: Terlambat melewati batas jam masuk.",
  "attendance": {
    "id": 3,
    "attendance_date": "2026-12-07",
    "check_in_time": "07:14:05",
    "status": "telat",
    "source": "rust_scan",
    "client_scan_uuid": "7c9e6679-7425-40de-944b-e07fc1f90ae7"
  },
  "student": {
    "id": 2,
    "nis": "2026002",
    "full_name": "Siti Aminah",
    "class_name": "X-A",
    "student_type": "reguler"
  }
}
```

#### Skenario Response `404 Not Found` — Invalid / Inactive QR (`DENIED_INVALID_QR`)
Dikembalikan apabila `qr_token` tidak ditemukan atau siswa `is_active = false`:
```json
{
  "decision": "DENIED",
  "reason_code": "DENIED_INVALID_QR",
  "audio_cue": "alert_red",
  "message": "Kartu QR tidak ditemukan atau siswa tidak aktif.",
  "student": null
}
```

#### Skenario Response `403 Forbidden` — Suspended (`DENIED_SUSPENDED`)
Dikembalikan apabila siswa berstatus `is_suspended = true`:
```json
{
  "decision": "DENIED",
  "reason_code": "DENIED_SUSPENDED",
  "audio_cue": "alert_red",
  "message": "Siswa sedang dalam masa skorsing: Masa skorsing 3 hari",
  "student": {
    "id": 3,
    "nis": "2026003",
    "full_name": "Budi Santoso",
    "class_name": "XI-IPA-1",
    "student_type": "reguler",
    "is_suspended": true,
    "suspension_reason": "Masa skorsing 3 hari"
  }
}
```

#### Skenario Response `409 Conflict` — Already Recorded (`DENIED_ALREADY_RECORDED`)
Dikembalikan apabila `(student_id, attendance_date)` sudah tercatat di tabel `attendances` (baik karena sudah scan sebelumnya, sudah ada izin/sakit pondok `izin`/`sakit`, atau terjadi *race condition* duplicate key `1062` / duplikasi `client_scan_uuid`):
```json
{
  "decision": "DENIED",
  "reason_code": "DENIED_ALREADY_RECORDED",
  "audio_cue": "warning",
  "message": "Siswa sudah memiliki catatan kehadiran hari ini dengan status 'izin'.",
  "existing_attendance": {
    "attendance_date": "2026-12-07",
    "status": "izin",
    "source": "pondok_web",
    "check_in_time": null
  },
  "student": {
    "id": 4,
    "nis": "2026004",
    "full_name": "Zaki Mubarak",
    "class_name": "XI-IPA-1",
    "student_type": "pondok"
  }
}
```

#### Error Responses Lain pada `POST /api/v1/scan`:
- `400 Bad Request` (`INVALID_PAYLOAD`): JSON malformed, `qr_token` kosong, atau format `scanned_at` / `client_scan_uuid` tidak valid.
- `401 Unauthorized` (`UNAUTHORIZED`): Header Bearer hilang / JWT tidak valid / kedaluwarsa.
- `403 Forbidden` (`FORBIDDEN_ROLE`): Klaim `role` pada JWT bukan `petugas` atau `admin`.
- `500 Internal Server Error` (`INTERNAL_ERROR`): Kegagalan internal tak terduga (tanpa stack trace atau pesan SQL).

---

### 3.5 `POST /api/v1/scan/batch` (`engine-rust`)
Menyinkronkan antrean hasil scan offline dari perangkat petugas secara **idempotent** berdasarkan `client_scan_uuid`.

**Headers**: `Authorization: Bearer <jwt_token>`

**Request JSON**:
```json
{
  "items": [
    {
      "client_scan_uuid": "550e8400-e29b-41d4-a716-446655440000",
      "qr_token": "TEST_QR_PONDOK_01",
      "scanned_at": "2026-12-07T06:45:12+07:00"
    },
    {
      "client_scan_uuid": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "qr_token": "TEST_QR_SKORSING_03",
      "scanned_at": "2026-12-07T07:12:00+07:00"
    }
  ]
}
```
- `items`: array, required, minimal `1` item, maksimal `500` item (`MAX_BATCH_SIZE`).
- Setiap item wajib memuat `client_scan_uuid` (string unik maks 64 karakter), `qr_token` (string 1–64), dan `scanned_at` (ISO 8601 / RFC 3339 dengan offset/UTC untuk menentukan `attendance_date` dan `check_in_time` lokal).

**Response `200 OK` (Ringkasan & Daftar Error Item)**:
Setiap item dengan `client_scan_uuid` yang sudah tersimpan sebelumnya dilewati (`skipped_duplicates`) agar bersifat idempotent, sementara item valid disimpan dengan `source = 'rust_offline_sync'`:
```json
{
  "status": "success",
  "processed": 3,
  "inserted": 1,
  "skipped_duplicates": 1,
  "errors": [
    {
      "client_scan_uuid": "9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d",
      "qr_token": "TEST_QR_SKORSING_03",
      "reason_code": "DENIED_SUSPENDED",
      "message": "Siswa sedang dalam masa skorsing: Masa skorsing 3 hari"
    }
  ]
}
```

**Kode `reason_code` Item pada `errors`**:
- `DENIED_INVALID_QR` — `qr_token` tidak ditemukan atau siswa `is_active = false`.
- `DENIED_SUSPENDED` — Siswa `is_suspended = true`, tidak dicatat hadir.
- `DENIED_ALREADY_RECORDED` — Siswa sudah memiliki baris kehadiran di `attendance_date` tersebut.
- `INVALID_ITEM` — `client_scan_uuid` kosong/terlalu panjang, `qr_token` kosong, atau format `scanned_at` tidak valid.

**Error Level Request pada `POST /api/v1/scan/batch`**:
- `400 Bad Request` (`INVALID_PAYLOAD`): Payload JSON rusak.
- `401 Unauthorized` (`UNAUTHORIZED`): Token JWT tidak valid / kedaluwarsa.
- `403 Forbidden` (`FORBIDDEN_ROLE`): Role bukan `petugas` / `admin`.
- `422 Unprocessable Entity` (`BATCH_SIZE_EXCEEDED` / `EMPTY_BATCH`): Jumlah `items` kosong (`0`) atau melebihi `MAX_BATCH_SIZE` (`500`).
