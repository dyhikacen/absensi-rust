# Panduan Desain UI/UX — Minimalis, Klasik, Flat, Monokrom

Panduan ini berlaku wajib untuk seluruh antarmuka **Web Laravel (Blade + Tailwind/CSS)** maupun **Aplikasi Mobile Flutter (`mobile-flutter/`)** agar konsisten, cepat dimuat pada jaringan terbatas, bebas distraksi visual, dan sangat mudah dioperasikan di lapangan.

---

## 1. Filosofi Desain
- **Minimalis & Klasik**: Tata letak bersih berbasis grid terstruktur, tipografi jelas, garis batas (*hairline border*) tegas tanpa dekorasi berlebihan.
- **Flat & Zero Gradient**: **Dilarang** menggunakan `linear-gradient`, `radial-gradient`, efek *glassmorphism*, atau bayangan (*drop-shadow*) tebal. Kedalaman elemen cukup dibedakan melalui kontras warna latar dan border tipis `1px solid #E2E8F0` / `#CBD5E1`.
- **Monokrom Utama (Maksimal 3 Warna Utama)**: Seluruh kerangka halaman didominasi warna netral monokrom, sedangkan warna aksen solid hanya dipakai sebagai **indikator status fungsional**.

---

## 2. Palet Warna Resmi

### 2.1 Warna Utama Monokrom (Kerangka UI)
| Peran Warna | Kode Hex | Penggunaan |
| :--- | :--- | :--- |
| **Pure White (Surface)** | `#FFFFFF` | Latar kartu (*card*), tabel, modal, input form, dan panel konten utama. |
| **Slate Canvas (Background)** | `#F8FAFC` | Latar belakang utama halaman (*page canvas*), header tabel, dan baris zebra ringan. |
| **Deep Slate / Ink (Primary)** | `#0F172A` | Teks judul, teks isi utama, tombol primer solid (`#0F172A` teks `#FFFFFF`), dan sidebar/navbar aktif. |
| **Secondary Slate (Supporting)** | `#334155` | Teks sekunder, label kolom, ikon navigasi, dan border penekanan (turunan langsung skala `#0F172A` + garis `#E2E8F0` / `#CBD5E1`). |

### 2.2 Warna Fungsional Solid (Khusus Status Kehadiran & Hasil Scan)
Warna fungsional **hanya** digunakan untuk badge status, banner umpan balik hasil scan QR, dan indikator metrik krusial:

| Status | Latar Solid (Full Screen Scan / Badge Utama) | Latar Lembut (Badge Tabel Web) | Warna Teks / Border | Penggunaan |
| :--- | :--- | :--- | :--- | :--- |
| **Hadir (Lolos)** | `#16A34A` (teks `#FFFFFF`) | `#DCFCE7` | `#166534` | Hasil scan `hadir` tepat waktu |
| **Telat (Peringatan)** | `#CA8A04` / `#D97706` (teks `#FFFFFF`) | `#FEF3C7` | `#92400E` | Hasil scan `telat` melewati `late_threshold_time` |
| **Ditolak / Skorsing / Alpa** | `#DC2626` (teks `#FFFFFF`) | `#FEE2E2` | `#991B1B` | Scan ditolak (`DENIED_SUSPENDED`, `DENIED_ALREADY_SCANNED`), atau status `alpa` |
| **Izin / Sakit Pondok** | - | `#F1F5F9` | `#334155` | Badge status `sakit` / `izin` pada tabel web (tetap monokrom klasik) |

---

## 3. Tipografi
- **Font Utama (Web & Mobile)**: `Inter`, `-apple-system`, `BlinkMacSystemFont`, `"Segoe UI"`, `Roboto`, `sans-serif` (atau system font native tanpa membebani bandwidth font CDN besar jika offline/terbatas).
- **Font Monospace**: `ui-monospace`, `SFMono-Regular`, `Menlo`, `monospace` — khusus untuk menampilkan `NIS`, `qr_token`, jam (`06:45:12`), dan angka tabel (`font-variant-numeric: tabular-nums`).
- **Skala Ukuran Minimum**:
  - Judul Halaman (`h1`): `20px`–`24px`, font-weight `700`, `#0F172A`, `letter-spacing: -0.01em`.
  - Judul Kartu (`h2`): `16px`–`18px`, font-weight `600`, `#0F172A`.
  - Teks Isi & Sel Tabel: `14px` (`0.875rem`), line-height `1.5`, `#0F172A` / `#334155`.
  - Label Form & Helper Text: `12px`–`13px`, font-weight `500`, `#334155`.

---

## 4. Aturan Mobile-First & Ergonomi Sentuhan
1. **Ukuran Target Sentuh (`>= 44px`)**:
   - Seluruh tombol aksi (`<button>`, `<a>` bertampilan tombol), input form, select dropdown, dan item navigasi **wajib memiliki tinggi minimal `44px`** (`min-h-[44px]` di web / `minimumSize: Size.fromHeight(44)` di Flutter) agar mudah ditekan di layar sentuh saat berdiri di gerbang sekolah maupun oleh pengurus pondok.
2. **Responsivitas Web Laravel (Pengurus Pondok & Admin)**:
   - Tata letak dirancang mulai dari viewport mobile (`360px` ke atas) terlebih dahulu (`mobile-first`), lalu melebar rapi menjadi multi-kolom pada tablet/desktop (`md:` / `lg:`).
   - Pada layar kecil, tabel data wajib mendukung *horizontal scroll* bersih dalam kontainer berborder atau beralih menjadi daftar kartu monokrom agar tidak pernah meluap (*overflow*) ke samping halaman.
   - Navigasi mobile menggunakan menu drawer/topbar sederhana dengan area klik minimal `44px`.
3. **Antarmuka Pemindai Mobile Flutter (`mobile-flutter`)**:
   - **Viewport Kamera Dominan**: Area kamera pemindai QR menempati porsi atas layar secara jelas, dilengkapi status koneksi kecil (`ONLINE` / `OFFLINE MODE • X Antrean`) di bar atas tanpa elemen dekoratif.
   - **Banner Hasil Scan Instan**: Setelah QR terbaca, tampilkan kartu hasil berukuran besar dengan warna blok solid penuh kontras (Hijau Hadir / Kuning Telat / Merah Ditolak beserta nama siswa, kelas, NIS, dan alasan skorsing jika ditolak) sehingga petugas langsung melihat hasil hanya dengan lirikan sekilas.

---

## 5. Panduan Visual Dashboard Kepala Sekolah (`Chart.js`)
- Gunakan grafik **Bar Chart** atau **Line Chart** `Chart.js` yang flat (tanpa gradien fill).
- Warna batang/garis utama menggunakan palet monokrom (`#0F172A` untuk jumlah Alpa/Ketidakhadiran, `#334155` atau `#94A3B8` untuk Keterlambatan, atau maksimal aksen merah/kuning solid tipis bila membedakan seri kritis).
- Grid line tipis (`#E2E8F0`), tanpa border kotak luar yang berat, dan selalu tampilkan tabel peringkat pendukung di bawah grafik (Daftar 10 Siswa Paling Sering Terlambat & 10 Siswa Paling Jarang Hadir) dengan filter tanggal dan kelas yang responsif.
