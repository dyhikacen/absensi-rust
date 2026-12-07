# Flutter Rules — Standar Pengembangan `mobile-flutter/` (Tahap Berikutnya)

Dokumen ini menjadi standar wajib saat folder `mobile-flutter/` dibuat dan dikembangkan untuk perangkat Android Petugas Piket / OSIS.

## 1. Peran Aplikasi & Batasan Scope
- Aplikasi mobile **khusus** digunakan oleh Petugas Piket / OSIS (`petugas`) atau `admin` untuk:
  1. Login menggunakan email & password (`POST /api/v1/auth/login`).
  2. Mengunduh cache daftar siswa aktif dan jadwal jam sekolah (`GET /api/v1/students/offline-cache`).
  3. Memindai kartu QR siswa secara beruntun (online real-time maupun offline-first).
  4. Menyimpan dan menyinkronkan antrean hasil scan offline (`POST /api/v1/scan/batch`).
- Jangan menambahkan fitur admin CRUD siswa/kelas, input izin pondok, atau halaman siswa mandiri di aplikasi Flutter.

## 2. Arsitektur State Management & Struktur Kode
- Gunakan arsitektur fitur yang bersih (*feature-first* atau *clean layering*: `core/`, `data/`, `domain/`, `presentation/`) dengan state management yang konsisten dan terprediksi (misal `Riverpod` atau `Bloc/Cubit` — hindari logika HTTP/SQLite langsung di dalam Widget `build()`).
- Seluruh model JSON (`LoginResponse`, `StudentCacheItem`, `ScanRequest`, `ScanResponse`, `BatchSyncResponse`) wajib disinkronkan 1:1 dengan `docs/API_CONTRACT.md` mengikuti `.agents/skills/api-sync/SKILL.md`.
- Pisahkan konfigurasi `BASE_URL` API melalui `--dart-define` / environment flavor; dilarang hardcode URL production atau kredensial akun uji di kode aplikasi.

## 3. Keamanan Penyimpanan Token & Offline Queue
- **Token JWT**: Wajib disimpan di **`flutter_secure_storage`** (terenkripsi oleh Android Keystore). Dilarang keras menyimpan JWT di `SharedPreferences`, SQLite plaintext, atau file lokal biasa.
- **Data Cache Siswa & Antrean Offline**:
  - Simpan cache siswa (`students_cache`) dan antrean scan belum terkirim (`pending_scans`) di penyimpanan lokal terstruktur (`sqflite` atau `hive`).
  - Setiap hasil scan yang dibuat di aplikasi wajib membangkitkan **`client_scan_uuid` (UUID v4)** baru secara unik **tepat pada saat scan dilakukan** beserta timestamp `scanned_at` (ISO 8601 dengan offset zona waktu perangkat) sebelum disimpan atau dikirim.
  - **Aturan Pembersihan Antrean**: Sebuah item pada `pending_scans` hanya boleh dihapus dari penyimpanan lokal setelah server mengembalikan status final untuk `client_scan_uuid` tersebut (`recorded_hadir`, `recorded_telat`, `duplicate_ignored`, `denied_suspended`, `denied_already_scanned`, `rejected_not_found`, atau `rejected_inactive`). Item yang gagal karena error jaringan / server `5xx` harus tetap bertahan di antrean untuk di-retry.

## 4. Penanganan Kamera, Mode Offline & Feedback Lapangan
- **Kamera QR**:
  - Tangani izin kamera (`Permission.camera`) secara ramah dengan tombol retry dan instruksi membuka pengaturan sistem jika ditolak permanen.
  - Terapkan **debounce / cooldown pemindaian** (misal 1.5–2 detik per `qr_token` yang sama) agar satu kartu tidak memicu puluhan scan beruntun dalam sekejap sebelum petugas menurunkan kartu.
- **Mode Offline Otomatis**:
  - Sebelum atau saat scan online gagal karena timeout/tidak ada koneksi internet, aplikasi langsung melakukan **validasi lokal** terhadap cache SQLite/Hive (`students_cache` + daftar scan lokal hari ini + `late_threshold_time` dari cache jadwal):
    - Jika `is_suspended == true` -> langsung tampilkan layar merah **DITOLAK (SKORSING)** dan jangan masukkan ke antrean hadir.
    - Jika sudah ada di antrean/scan lokal hari ini -> tampilkan peringatan **SUDAH TERCATAT HARI INI**.
    - Jika belum tercatat & valid -> simpan ke `pending_scans` dan tampilkan indikator kuning/hijau sesuai waktu lokal (`Menunggu Sinkronisasi`).
  - Saat koneksi pulih (atau lewat tombol **"Sinkronkan Sekarang"**), kirim antrean secara bertahap per batch (maksimal 100–500 item per request) ke `POST /api/v1/scan/batch`.
- **Feedback Visual & Audio**:
  - Sesuaikan UI dengan `docs/DESIGN.md`: dasar monokrom bersih, blok status solid penuh kontras (Hijau Hadir, Kuning Telat, Merah Ditolak), serta efek bunyi/getar singkat yang jelas di gerbang sekolah yang ramai.
  - Tinggi seluruh tombol interaktif minimal `44dp` (`44px`).
