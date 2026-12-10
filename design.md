# design.md — Panduan UI/UX Tema Biru Korporat
## CV Putra Jaya Logistik (PJL)

> Platform: **Web (Laravel + Tailwind CSS + MySQL XAMPP)** dan **Mobile Supir (Flutter)**.
> Gaya: light-mode cerah, bersih, profesional. Dominasi **Biru Korporat**. **Tidak ada oranye/cokelat. Tidak ada QR Code.**
> Referensi tata letak: (1) Web Dashboard Light SaaS, (2) Mobile UI 15 layar grid 3x5.

---

## 0. Prinsip Desain

1. **Terang & lega:** kanvas `#F1F5F9`, kartu putih `rounded-2xl`, shadow sangat halus.
2. **Biru satu-satunya warna merek.** Warna lain hanya untuk status semantik.
3. **Satu aksi utama per layar** (tombol biru penuh).
4. **Zero QR Code:** tidak ada ikon scan, kamera scanner, library QR, atau ilustrasi QR. Nomor kontainer diketik manual.
5. **Role-aware UI:** menu yang tidak berhak **tidak dirender** (bukan sekadar disabled), dan server tetap menolak dengan HTTP 403.
6. **Sidebar web bersih:** DILARANG ada toggle/switch role di pojok kiri bawah.
7. Bahasa antarmuka: **Bahasa Indonesia**.
8. Ilustrasi utama: **truk kontainer** (biru/navy) untuk banner, empty state, Splash, dan Welcome.

---

## 1. Palet Warna (Web & Mobile)

### 1.1 Warna Merek
| Token | Hex | Penggunaan |
|---|---|---|
| `primary` | `#2563EB` | Tombol utama, indikator aktif, link, fokus input, aksen interaktif |
| `primary-hover` | `#1D4ED8` | Hover tombol utama |
| `primary-pressed` | `#1E40AF` | State ditekan (mobile) |
| `navy` | `#0B1F3A` | Header mobile, judul utama, tombol aksen gelap, kanvas presentasi Figma |
| `ocean` | `#0284C7` | Chart sekunder, aksen sekunder |
| `sky` | `#38BDF8` | Chart, grafik batang mini, highlight |
| `ice` | `#EFF6FF` | Latar pill menu aktif sidebar, kartu sorotan |
| `ice-border` | `#BFDBFE` | Border pada `ice` |

### 1.2 Surface & Teks
| Token | Hex | Penggunaan |
|---|---|---|
| `canvas` | `#F1F5F9` (alt `#F8FAFC`) | Latar halaman |
| `card` | `#FFFFFF` | Kartu (`rounded-2xl`) |
| `border` | `#E2E8F0` | Border kartu, divider, input |
| `text` | `#0F172A` | Teks utama |
| `text-muted` | `#64748B` | Teks sekunder |
| `text-disabled` | `#94A3B8` | Disabled |

### 1.3 Status Semantik
| Status | Aksen | Latar | Teks badge (kontras) | Dipakai untuk |
|---|---|---|---|---|
| Aktif / Selesai | `#10B981` | `#ECFDF5` | `#047857` | akun `active`, DO `selesai`, unit `tersedia`, invoice `lunas` |
| Pending / Menunggu ACC | `#F59E0B` | `#FFFBEB` | `#B45309` | akun `pending`, invoice `belum_dibayar`, DO `siap_berangkat` |
| Dalam Perjalanan | `#2563EB` | `#EFF6FF` | `#1D4ED8` | DO/unit `dalam_perjalanan` |
| Terkunci / Maintenance | `#EF4444` | `#FEF2F2` | `#B91C1C` | unit `terkunci_servis`, akun `rejected`, DO `dibatalkan`, error |

### 1.4 Palet Chart (urutan seri)
`#2563EB` → `#38BDF8` → `#0284C7` → `#0B1F3A` → `#93C5FD` → `#CBD5E1`

---

## 2. Aset Logo Resmi PJL

File logo resmi perusahaan disediakan oleh pemilik proyek dan diletakkan pada slot berikut. **Jangan menggambar ulang atau mengganti logo.** Bila file belum ada, tampilkan placeholder (kotak `#EFF6FF` dengan inisial "PJL" biru) dan jangan crash.

| Platform | Path file | Catatan |
|---|---|---|
| Web Laravel | `public/images/logo-pjl.png` | Disarankan PNG transparan, min. 512 px sisi terpanjang |
| Mobile Flutter | `assets/images/logo_pjl.png` | Daftarkan di `pubspec.yaml` bagian `flutter: assets:` |

### 2.1 Titik Pemakaian Logo
| Lokasi | Ukuran | Aturan |
|---|---|---|
| Header sidebar Web | tinggi 40 px, di sebelah teks "Putra Jaya Logistik" | Dalam kotak `rounded-xl` latar `#EFF6FF` bila logo transparan |
| Halaman Login Web | tinggi 56 px, tengah atas kartu login | Di atas judul "Masuk" |
| Splash Screen Mobile | lebar 120 px, tengah layar | Di atas latar gradien biru → navy; gunakan versi logo yang terbaca di latar gelap (boleh dalam kartu putih `rounded-2xl`) |
| Welcome Screen Mobile | tinggi 40 px, kiri atas | Di atas ilustrasi truk |
| Kop Surat Jalan (PDF) | tinggi 64 px, kiri kop | Berdampingan dengan nama & alamat perusahaan |
| Kop Invoice (PDF) | tinggi 64 px, kiri kop | Sama dengan Surat Jalan |

Pemuatan logo untuk PDF (DomPDF) memakai path absolut: `public_path('images/logo-pjl.png')` atau data URI base64 agar tidak gagal di XAMPP.

---

## 3. Tipografi (Inter)

Font: **Inter** (fallback `ui-sans-serif, system-ui, sans-serif`). Angka tabel: `font-variant-numeric: tabular-nums`.

| Token | Web (px/lh) | Mobile (sp/lh) | Weight | Penggunaan |
|---|---|---|---|---|
| `display` | 32 / 40 | 28 / 36 | 700 | Judul Welcome, angka KPI besar |
| `h1` | 24 / 32 | 24 / 32 | 700 | Judul halaman, "Halo, Admin!" |
| `h2` | 20 / 28 | 20 / 28 | 600 | Judul kartu/section |
| `h3` | 16 / 24 | 16 / 24 | 600 | Sub-judul, judul list |
| `body` | 14 / 20 | 14 / 20 | 400 | Isi |
| `body-strong` | 14 / 20 | 14 / 20 | 600 | Nilai penting |
| `caption` | 12 / 16 | 12 / 16 | 500 | Label, metadata, badge |
| `overline` | 11 / 16 | 11 / 16 | 600 | Label kategori huruf kapital, letter-spacing 0.04em |
| `button` | 14 / 20 | 16 / 24 | 600 | Teks tombol |

### 3.1 Spacing, Radius, Elevasi
| Token | Nilai |
|---|---|
| Skala spacing | 4, 8, 12, 16, 20, 24, 32, 40 px |
| Radius kartu | 16 px (`rounded-2xl`) |
| Radius tombol/input | 12 px (`rounded-xl`) |
| Radius pill/badge | 9999 px |
| Shadow kartu | `0 1px 2px rgba(15,23,42,.04), 0 4px 16px rgba(15,23,42,.04)` |
| Shadow tombol utama | `0 6px 16px rgba(37,99,235,.25)` |
| Focus ring | 2 px `#2563EB` alpha .35, offset 2 px |

### 3.2 Breakpoint Web
| Lebar | Perilaku |
|---|---|
| `≥1280px` | Sidebar 264 px tetap, konten maks 1440 px, KPI 4 kolom |
| `1024–1279px` | Sidebar 240 px, KPI 4 kolom |
| `768–1023px` | Sidebar jadi drawer, KPI 2 kolom |
| `<768px` | 1 kolom, tabel jadi kartu |

---

## 4. Spesifikasi Layout Web (Light Blue SaaS)

### 4.1 App Shell
```
┌──────────────┬──────────────────────────────────────────────┐
│  Sidebar     │ Topbar: [ Search ........ ]   🔔  Avatar ▾    │
│  (putih)     ├──────────────────────────────────────────────┤
│              │ Halo, {Nama}! 👋            [ Tanggal ▾ ]     │
│              │ Subjudul ringkasan                            │
│              │ [KPI][KPI][KPI][KPI]                          │
│              │ [Banner Sorotan   ][ Donut Chart ]            │
│              │ [ List Terbaru    ][ Top List    ]            │
└──────────────┴──────────────────────────────────────────────┘
```
Kanvas `bg-slate-100`, padding konten 24–32 px. Sidebar dan kartu putih `rounded-2xl` dengan shadow halus; sidebar melayang dengan margin 12 px.

### 4.2 Sidebar (Bersih, TANPA Toggle Role)
Struktur atas → bawah:
1. **Header logo:** `logo-pjl.png` (tinggi 40 px) + teks "Putra Jaya Logistik" (h3 navy) + sub-label "Sistem Operasional" (caption muted).
2. **Daftar menu** sesuai role (§4.3).
3. **Kartu bantuan** di bawah: ikon headset di latar `#EFF6FF`, "Butuh bantuan?", teks singkat, tombol `Hubungi Admin`.
4. **DILARANG:** toggle/switch role, dropdown ganti role, tombol demo role, atau tombol sejenis di pojok kiri bawah.

State item menu:
| State | Gaya |
|---|---|
| Default | ikon & teks `#64748B`, tinggi 44 px, `rounded-xl`, `px-3` |
| Hover | latar `#F8FAFC`, teks `#0F172A` |
| **Aktif** | **pill** latar `#EFF6FF`, border `#BFDBFE`, teks & ikon `#2563EB`, weight 600 |
| Fokus keyboard | ring biru 2 px |

### 4.3 Menu per Role

**1. Super Admin** (`role = super_admin`)
| # | Menu | Keterangan |
|---|---|---|
| 1 | Dashboard | Ringkasan operasional + bengkel |
| 2 | Persetujuan Akun | Badge angka akun `pending` (kuning) |
| 3 | Delivery Order (DO) | CRUD DO + cetak Surat Jalan |
| 4 | Live GPS & Bukti Foto | Peta + timeline 3 foto |
| 5 | Maintenance & Bengkel | Grup (submenu): Ringkasan Bengkel, Transaksi Maintenance, Status Armada & Kunci Unit, Riwayat Servis & Sparepart |
| 6 | Master Supir | CRUD + upload foto profil |
| 7 | Master Unit | CRUD unit |
| 8 | Master Customer | CRUD customer |
| 9 | Invoice | CRUD + cetak PDF |

**2. Admin Operasional** (`role = admin`)
Hanya: Dashboard, Delivery Order (DO), Live GPS & Bukti Foto, Master Supir, Master Unit, Master Customer, Invoice.
**Dilarang menampilkan** `Persetujuan Akun` dan seluruh CRUD `Maintenance & Bengkel`.

**3. Panel Mekanik** (`role = mekanik`)
Hanya: Ringkasan Bengkel, Transaksi Maintenance, Status Armada & Kunci Unit, Riwayat Servis & Sparepart.
**Dilarang menampilkan** Delivery Order, Master Customer, Invoice (serta Persetujuan Akun, Master Supir, Live GPS).

### 4.4 Matriks Akses Web
| Modul | Super Admin | Admin | Mekanik |
|---|---|---|---|
| Dashboard | ✔ | ✔ | — (pakai Ringkasan Bengkel) |
| Persetujuan Akun | ✔ | — | — |
| Delivery Order + Surat Jalan | ✔ | ✔ | — |
| Live GPS & Bukti Foto | ✔ | ✔ | — |
| Master Supir | ✔ | ✔ | — |
| Master Unit | ✔ | ✔ (tidak bisa mengubah status `terkunci_servis`) | — |
| Master Customer | ✔ | ✔ | — |
| Invoice | ✔ | ✔ | — |
| Ringkasan Bengkel | ✔ | — | ✔ |
| Transaksi Maintenance | ✔ | — | ✔ |
| Status Armada & Kunci Unit | ✔ | — | ✔ |
| Riwayat Servis & Sparepart | ✔ | — | ✔ |

### 4.5 Topbar
- Search input `rounded-2xl`, border `#E2E8F0`, placeholder per role: Super Admin/Admin *"Cari DO, supir, unit, atau customer..."*; Mekanik *"Cari unit, plat, atau servis..."*.
- Ikon lonceng dengan titik `#EF4444` bila ada notifikasi.
- Avatar + nama + role + dropdown (Profil, Keluar).
- Filter tanggal: kartu putih dengan ikon kalender, "Hari ini", tanggal, chevron.

### 4.6 Kartu KPI Pastel (4 kartu + grafik batang mini)
Struktur: kotak ikon 48 px `rounded-xl` berlatar pastel, label (caption muted), nilai (display/h1), delta (caption berwarna), **mini bar chart** 3–5 batang di kanan bawah.

**Dashboard Super Admin / Admin**
| Kartu | Latar ikon pastel | Contoh | Delta | Batang |
|---|---|---|---|---|
| Total DO Hari Ini | `#EFF6FF` | 42 | ↑ +8% dari kemarin | `#2563EB` |
| DO Dalam Perjalanan | `#E0F2FE` | 11 | ↑ +2 | `#38BDF8` |
| Menunggu Berangkat | `#FFFBEB` | 3 | ↓ −2 | `#F59E0B` |
| Tingkat Selesai | `#ECFDF5` | 97% | ↑ +1% | `#10B981` |

**Ringkasan Bengkel (Mekanik)**
| Kartu | Contoh | Batang |
|---|---|---|
| Unit Sedang Servis | 4 | `#EF4444` |
| Unit Tersedia | 18 | `#10B981` |
| Servis Selesai Bulan Ini | 12 | `#2563EB` |
| Biaya Servis Bulan Ini | Rp 12.450.000 | `#38BDF8` |

### 4.7 Banner Sorotan
- Latar `#EFF6FF`, border `#BFDBFE`, `rounded-2xl`, padding 24 px.
- Kiri: judul h2 navy, deskripsi body muted (maks 3 baris), tombol **Dark** (`#0B1F3A`, teks putih, ikon panah, `rounded-full`).
- Kanan: **ilustrasi truk kontainer** (truk biru/navy membawa peti kemas, pin lokasi, garis rute). **Dilarang** ilustrasi/ikon QR Code.
- Teks:
  - Admin/Super Admin: **"Pantau Pengiriman Kontainer Real-Time"** — *"Setiap DO yang dimulai supir terlacak via Auto-GPS dan wajib dilengkapi 3 foto bukti lapangan."* — tombol `Buka Live GPS`.
  - Mekanik: **"Jaga Armada Tetap Prima"** — *"Unit yang diservis otomatis terkunci dan tidak bisa dipilih pada Delivery Order."* — tombol `Input Servis Baru`.

### 4.8 Donut Chart ("Statistik")
- Kartu putih, judul h2 + dropdown rentang ("7 hari terakhir"). Donut 160–200 px, tebal 24 px, teks tengah total + label. Legenda kanan: titik warna, label, persentase.
- Admin: Status DO — Selesai `#2563EB`, Dalam Perjalanan `#38BDF8`, Siap Berangkat `#93C5FD`, Dibatalkan `#CBD5E1`.
- Mekanik: Status Armada — Tersedia `#2563EB`, Dalam Perjalanan `#38BDF8`, Terkunci Servis `#0B1F3A`.

### 4.9 List Ber-Badge Pill
Baris: kotak ikon truk 40 px, judul (`DO-2026-0123`) + subjudul (customer), tanggal-jam muted, nilai/rute, **badge pill**, chevron.
Badge: tinggi 24 px, `px-3`, `rounded-full`, caption 600 huruf kapital, warna sesuai §1.3 (`SIAP BERANGKAT`, `DALAM PERJALANAN`, `SELESAI`, `DIBATALKAN`, `PENDING`, `ACTIVE`, `REJECTED`, `TERSEDIA`, `TERKUNCI SERVIS`, `LUNAS`, `BELUM DIBAYAR`).

### 4.10 Top List
Item bernomor (lingkaran 28 px), thumbnail, nama, subteks, nilai, progress bar `h-1.5` biru (`#2563EB` / `#38BDF8` / `#93C5FD`) di atas track `#E2E8F0`. Isi: "Supir Terbaik" (Admin) atau "Unit Paling Sering Servis" (Mekanik).

### 4.11 Tabel Data
Header sticky `#F8FAFC`; baris 56 px; divider `#E2E8F0`; hover `#F8FAFC`; aksi ikon Lihat/Ubah/Hapus (hapus merah, wajib konfirmasi); toolbar: pencarian, filter, tombol **+ Tambah** (primary); paginasi dengan halaman aktif pill biru. Mobile web: kartu bertumpuk.

### 4.12 Form & Input
Label di atas (caption 600), input tinggi 44 px `rounded-xl`, fokus border `#2563EB` + ring, error border `#EF4444` + pesan merah. Dropzone upload: border putus-putus `#BFDBFE`, latar `#EFF6FF`, pratinjau lingkaran 96 px, JPG/PNG maks 2 MB.

### 4.13 Komponen Khusus Halaman
- **Persetujuan Akun (Super Admin):** tab `Menunggu (n)` · `Disetujui` · `Ditolak`; kolom Nama, Email, No HP, Role, Tanggal daftar, Status, Aksi; tombol `Setujui` (primary) dan `Tolak` (outline merah, modal alasan opsional). Hanya Super Admin.
- **Master Supir:** form + upload `foto_profil` (otomatis tampil di Mobile).
- **Form DO:** pilih Customer, Supir, Unit (hanya `tersedia`; unit `terkunci_servis` tidak muncul), **Nomor Kontainer (input teks manual, tanpa QR)**, Ukuran (`20ft`/`40ft`), Nomor Segel, **Nomor NPE** (untuk ekspor/pelabuhan), Catatan Muatan, Lokasi Depo Asal, Lokasi Tujuan, Tanggal Muat, Tarif. Tombol `Cetak Surat Jalan` di detail DO.
- **Live GPS & Bukti Foto:** peta kiri (marker truk biru), panel kanan daftar DO aktif; klik DO menampilkan timeline 3 foto (`ambil_depo`, `tiba_tujuan`, `kembali_depo`) dengan stempel waktu & koordinat; tombol `Verifikasi` per foto.
- **Transaksi Maintenance (Mekanik/Super Admin):** pilih unit, keluhan, tanggal masuk, daftar item (sparepart/jasa) → total otomatis. Simpan = unit `terkunci_servis`.
- **Status Armada & Kunci Unit:** grid kartu unit (plat, merk, status, gembok merah). Tombol `Tandai Servis Selesai` untuk unit terkunci.
- **Invoice:** tabel, status `LUNAS` (hijau) / `BELUM DIBAYAR` (kuning), tombol `Cetak PDF`.

### 4.14 Modal, Toast, Empty State
Modal `rounded-2xl`, lebar 440 px, overlay `rgba(11,31,58,.5)`, ikon dalam lingkaran tint 56 px. Toast kanan atas `rounded-xl` hilang 4 dtk. Empty state: ilustrasi truk kontainer monokrom biru + teks + tombol aksi.

---

## 5. Spesifikasi Layout Cetak Surat Jalan (PDF)

Ukuran **A4 portrait**, margin 15 mm, font Inter (atau DejaVu Sans bila DomPDF tidak mengemas Inter), warna cetak: teks `#0F172A`, garis `#0B1F3A`, header tabel latar `#EFF6FF`.

```
┌──────────────────────────────────────────────────────────────┐
│ [LOGO PJL]  CV PUTRA JAYA LOGISTIK                           │
│             Alamat • Telp • Email                            │
│══════════════════════════════════════════════════════════════│
│                      SURAT JALAN                             │
│                  No. DO: DO-2026-0123                        │
├──────────────────────────────┬───────────────────────────────┤
│ Tanggal Kirim : 26 Nov 2026  │ Nopol Unit : B 9123 PJL       │
│ Customer      : PT ........  │ Nama Supir : ..............   │
│ Tujuan        : ..........   │ Depo Asal  : ..............   │
├──────────────────────────────┴───────────────────────────────┤
│ Rincian Muatan                                               │
│ ┌────────────┬────────┬────────────┬──────────┬────────────┐ │
│ │ No.Kontainer│ Ukuran │ No. Segel  │ No. NPE  │ Catatan    │ │
│ └────────────┴────────┴────────────┴──────────┴────────────┘ │
│                                                              │
│ Catatan: Barang diterima dalam kondisi baik dan lengkap.     │
├──────────────────┬──────────────────┬────────────────────────┤
│ Hormat Kami/Admin│      Supir       │       Penerima         │
│                  │                  │                        │
│   (tanda tangan) │  (tanda tangan)  │    (tanda tangan)      │
│ ( Nama jelas )   │ ( Nama supir )   │ ( Nama & cap )         │
└──────────────────┴──────────────────┴────────────────────────┘
```

Isi wajib:
| Elemen | Sumber data |
|---|---|
| Kop: logo + "CV Putra Jaya Logistik" + alamat/telepon | `public/images/logo-pjl.png` + konfigurasi perusahaan |
| Nomor DO | `delivery_orders.nomor_do` |
| Tanggal Kirim | `delivery_orders.tanggal_muat` |
| Tujuan Customer | `customers.nama_perusahaan` + `lokasi_tujuan` |
| Nomor Kontainer | `nomor_kontainer` |
| Ukuran | `ukuran_kontainer` (`20ft`/`40ft`) |
| Nomor Segel | `nomor_segel` (strip "-" bila kosong) |
| Nomor NPE | `nomor_npe` (strip "-" bila bukan ekspor) |
| Nopol Unit | `units.nomor_polisi` |
| Nama Supir | `users.name` (via `drivers`) |
| 3 kolom tanda tangan | **Hormat Kami/Admin**, **Supir**, **Penerima** (tinggi ruang TTD min. 25 mm) |

Aturan: tidak ada QR Code/barcode di dokumen. Nama file unduhan `SuratJalan_{nomor_do}.pdf`. Kop dan layout **Invoice** memakai gaya yang sama (logo, tabel tarif, total, jatuh tempo, rekening pembayaran, 1 kolom TTD).

---

## 6. Spesifikasi 15 Layar Mobile Supir (390 x 844 px, Grid 3x5)

Presentasi Figma: kanvas `#0B1F3A`, **3 baris x 5 kolom**, jarak antar frame 40 px, frame `rounded-3xl`, status bar gaya referensi. Urutan baca kiri→kanan, atas→bawah.

Aturan umum: padding horizontal 20 px; tombol utama tinggi 52 px `rounded-xl` `#2563EB`; input tinggi 52 px `rounded-xl`; header navy pada Beranda & Live GPS; bottom nav putih (ikon aktif `#2563EB`): **Beranda · Penugasan · Riwayat · Notifikasi · Profil**. **Tidak ada ikon/fitur scan QR.**

| # | Layar | Baris/Kolom |
|---|---|---|
| 1 | Splash | B1·K1 |
| 2 | Welcome | B1·K2 |
| 3 | Login (+ Modal Menunggu Persetujuan) | B1·K3 |
| 4 | Daftar Akun & Buat Password | B1·K4 |
| 5 | Reset Password | B1·K5 |
| 6 | Beranda Supir | B2·K1 |
| 7 | Daftar Penugasan DO | B2·K2 |
| 8 | Detail DO (input nomor kontainer manual) | B2·K3 |
| 9 | Unggah 3 Foto Bukti Wajib | B2·K4 |
| 10 | Live GPS Tracking | B2·K5 |
| 11 | Riwayat Pengiriman | B3·K1 |
| 12 | Detail Riwayat Terverifikasi | B3·K2 |
| 13 | Notifikasi | B3·K3 |
| 14 | Profil Supir | B3·K4 |
| 15 | Status Armada | B3·K5 |

**1. Splash** — Latar gradien vertikal `#2563EB → #0B1F3A`. Tengah: logo `assets/images/logo_pjl.png` (lebar 120 px, dalam kartu putih `rounded-2xl` bila perlu kontras), teks "Putra Jaya Logistik" putih, indikator loading tipis. Auto lanjut 2 dtk; bila token valid & akun `active` langsung ke Beranda.

**2. Welcome** — Latar atas ilustrasi truk kontainer dengan overlay gradien navy→biru. Logo PJL kiri atas. Judul "Selamat Datang di" + **"Putra Jaya Logistik"** (aksen `#38BDF8`), subteks *"Kelola pengantaran kontainer dengan mudah, tepat waktu, dan terlacak."* Tombol `Masuk` (navy), `Daftar Akun Baru` (outline putih). Tanpa login sosial.

**3. Login** — Judul "Masuk". Field `Email`, `Kata Sandi` (ikon mata), link `Lupa kata sandi?`, tombol `Masuk`, teks *"Belum punya akun? **Daftar**"*. Jika API membalas 403 `pending_approval`, tampilkan **Modal "Menunggu Persetujuan Super Admin"** (ikon jam di lingkaran `#FFFBEB`, judul, teks *"Akun Anda sudah terdaftar dan sedang ditinjau oleh Super Admin. Anda dapat masuk setelah akun disetujui."*, tombol `Mengerti`). Jika `rejected`: pesan *"Pendaftaran Anda ditolak. Hubungi Super Admin."*

**4. Daftar Akun & Buat Password** — Field `Nama Lengkap`, `Email`, `No. HP`, `Kata Sandi`, `Konfirmasi Kata Sandi` (indikator kekuatan). Role terkunci "Supir". Tombol `Daftar`. Sukses → akun `pending` → modal menunggu persetujuan → kembali ke Login.

**5. Reset Password** — Teks *"Masukkan email Anda untuk meminta kode reset kata sandi."* Field `Email` → `Kirim Kode`; langkah berikut: input kode 6 digit + kata sandi baru + konfirmasi. Tombol `Simpan Kata Sandi`.

**6. Beranda Supir** — Header navy: foto profil supir (**`foto_profil` yang diunggah Admin**, lingkaran 44 px, fallback inisial), "Halo, {Nama}!", sub nopol unit & status tugas (pill `standby`/`bertugas`), lonceng. **Kartu sorotan biru** (`#EFF6FF`, border `#BFDBFE`): "DO Aktif Anda", nomor DO, rute, tombol `Lihat Detail` (navy), ilustrasi truk kontainer. Ringkasan 3 mini-kartu: DO Hari Ini, Selesai, Menunggu. Section "Penugasan Terbaru".

**7. Daftar Penugasan DO** — Judul "Penugasan". Chip filter `Semua`, `Siap Berangkat`, `Dalam Perjalanan`. Kartu DO: nomor DO, customer, rute (depo → tujuan), tanggal muat, ukuran kontainer (pill `20ft`/`40ft`), badge status, chevron.

**8. Detail DO** — Header: tombol kembali, nomor DO, badge status. Kartu info: customer, depo asal → tujuan (garis rute vertikal biru), tanggal muat, ukuran, nomor segel, nomor NPE (bila ada), catatan muatan. **Input `Nomor Kontainer` (teks manual, placeholder `CONT001234`, huruf kapital otomatis, tanpa tombol scan/kamera).** Validasi `^[A-Z]{4}\d{6,7}$`. Tombol sticky `Mulai Perjalanan` (primary) → meminta izin lokasi → Auto-GPS aktif → layar 10.

**9. Unggah 3 Foto Bukti Wajib** — Judul "Bukti Lapangan". Tiga kartu bernomor: **1 Ambil di Depo**, **2 Tiba di Tujuan**, **3 Kembali ke Depo**. Tiap kartu: area foto, tombol `Ambil Foto` (kamera biasa) / `Ganti`, stempel waktu & koordinat, centang hijau bila terunggah, progress bar. Ringkas: *"2 dari 3 foto terunggah"*. Tombol `Selesaikan DO` **disabled sampai 3 foto lengkap**.

**10. Live GPS Tracking** — Peta penuh, rute garis `#2563EB`, marker truk biru, pin tujuan navy. Header transparan dengan tombol kembali. Bottom sheet `rounded-t-3xl`: nama customer/tujuan, nomor DO, kecepatan, chip *"Auto-GPS Aktif"* (hijau), lingkaran progres ETA, tombol `Unggah Foto Bukti` (primary) dan `Detail DO` (outline).

**11. Riwayat Pengiriman** — Search + filter bulan. List kartu: nomor DO, customer, tanggal selesai, rute, badge `SELESAI`, ikon "terverifikasi" (centang biru) bila semua foto `verified`.

**12. Detail Riwayat Terverifikasi** — Ringkasan DO, waktu mulai & selesai, durasi, nomor kontainer. Timeline 3 foto (thumbnail, waktu, koordinat) dengan label **"Terverifikasi oleh {Admin}"** + tanggal verifikasi. Tombol `Unduh Surat Jalan` (opsional).

**13. Notifikasi** — List: ikon lingkaran tint, judul, deskripsi, waktu, titik biru untuk belum dibaca. Jenis: DO baru ditugaskan, akun disetujui, foto diverifikasi, pengingat SIM. Aksi `Tandai Semua Dibaca`.

**14. Profil Supir** — Avatar 96 px (**foto dari Admin, read-only**), nama, email, No. HP. Kartu: Nomor SIM, Masa Berlaku SIM (badge kuning bila < 30 hari), Alamat. Menu: `Ubah Kata Sandi`, `Bantuan`, `Hubungi Admin`. Tombol `Keluar` (outline merah). Tidak ada tombol "Ubah Foto".

**15. Status Armada** — Kartu unit yang ditugaskan: nopol, kode unit, merk, jenis, tahun, badge status (`tersedia` hijau / `dalam_perjalanan` biru / `terkunci_servis` merah). Bila `terkunci_servis`: banner merah *"Unit sedang dalam servis bengkel"* + estimasi selesai. Riwayat servis singkat 3 terakhir.

---

## 7. Aturan Bisnis & State Interaksi Kritis

### 7.1 Registrasi & Persetujuan Akun
| Langkah | Perilaku |
|---|---|
| Daftar | Akun disimpan `status = pending` |
| Login saat `pending` | Tidak ada sesi/token; Web: halaman peringatan; Mobile: modal "Menunggu Persetujuan Super Admin" |
| Super Admin setujui | `status = active`, `approved_by`, `approved_at` terisi |
| Super Admin tolak | `status = rejected` |
Hanya Super Admin yang dapat menyetujui/menolak akun `admin`, `mekanik`, `supir`.

### 7.2 Siklus Status Unit
`tersedia` →(Mulai Perjalanan)→ `dalam_perjalanan` →(DO selesai)→ `tersedia`
`tersedia` →(Mekanik input servis)→ **`terkunci_servis`** →(servis `selesai`)→ `tersedia`
Unit `terkunci_servis` tidak muncul di dropdown Form DO (UI **dan** server).

### 7.3 Siklus Status DO
`siap_berangkat` → `dalam_perjalanan` → `selesai` | `dibatalkan`.

### 7.4 Zero QR Code
Nomor kontainer selalu manual. Format: `^[A-Z]{4}\d{6,7}$`. Pesan error: *"Format nomor kontainer tidak valid. Contoh: CONT001234"*.

### 7.5 3 Foto & Auto-GPS
Tiga tahap wajib (`ambil_depo`, `tiba_tujuan`, `kembali_depo`). `Selesaikan DO` disabled hingga lengkap. Saat `Mulai Perjalanan`, kirim koordinat tiap 10–15 dtk. Izin lokasi ditolak → perjalanan tidak dapat dimulai. Offline → antrekan lokal dan kirim ulang saat online.

### 7.6 State Komponen
| Komponen | Default | Hover/Press | Fokus | Disabled | Loading | Error |
|---|---|---|---|---|---|---|
| Primary | `#2563EB` | `#1D4ED8` / `#1E40AF` | ring biru | `#BFDBFE` | spinner putih | — |
| Dark | `#0B1F3A` | `#12305A` | ring | `#94A3B8` | spinner | — |
| Outline | border biru | bg `#EFF6FF` | ring | border `#E2E8F0` | spinner biru | — |
| Input | border `#E2E8F0` | `#CBD5E1` | border `#2563EB` + ring | bg `#F1F5F9` | — | border `#EF4444` + pesan |
| Pill menu | transparan | `#F8FAFC` | ring | — | — | — |
| Kartu | putih | shadow naik | ring | opasitas 60% | skeleton `#E2E8F0` | banner merah |

Empty: ilustrasi truk kontainer. Loading: skeleton shimmer. Error jaringan: banner `#FEF2F2` + `Coba Lagi`. Sesi habis: redirect Login + toast. Hapus: modal konfirmasi merah.

### 7.7 Aksesibilitas
Kontras ≥ 4.5:1; target sentuh ≥ 48 dp; status selalu disertai teks/ikon; animasi 150–250 ms.

---

## 8. Implementasi Tailwind CSS (Web)

`tailwind.config.js`
```js
module.exports = {
  content: ['./resources/**/*.blade.php', './resources/**/*.js'],
  theme: {
    extend: {
      fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
      colors: {
        brand: { DEFAULT: '#2563EB', hover: '#1D4ED8', pressed: '#1E40AF' },
        navy: '#0B1F3A', ocean: '#0284C7', sky: '#38BDF8',
        ice: { DEFAULT: '#EFF6FF', border: '#BFDBFE' },
        canvas: '#F1F5F9',
        ink: { DEFAULT: '#0F172A', muted: '#64748B', disabled: '#94A3B8' },
        line: '#E2E8F0',
        status: {
          success: '#10B981', 'success-bg': '#ECFDF5',
          warning: '#F59E0B', 'warning-bg': '#FFFBEB',
          info: '#2563EB',    'info-bg': '#EFF6FF',
          danger: '#EF4444',  'danger-bg': '#FEF2F2',
        },
      },
      borderRadius: { '2xl': '16px', xl: '12px' },
      boxShadow: {
        card: '0 1px 2px rgba(15,23,42,.04), 0 4px 16px rgba(15,23,42,.04)',
        cta: '0 6px 16px rgba(37,99,235,.25)',
      },
    },
  },
  plugins: [require('@tailwindcss/forms')],
};
```

`resources/css/app.css`
```css
@import url('https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap');
@tailwind base;
@tailwind components;
@tailwind utilities;

@layer base {
  body { @apply bg-canvas font-sans text-ink antialiased; font-variant-numeric: tabular-nums; }
}
@layer components {
  .card         { @apply rounded-2xl border border-line bg-white p-5 shadow-card; }
  .btn          { @apply inline-flex h-11 items-center justify-center gap-2 rounded-xl px-5 text-sm font-semibold transition focus:outline-none focus-visible:ring-2 focus-visible:ring-brand/40 focus-visible:ring-offset-2 disabled:cursor-not-allowed; }
  .btn-primary  { @apply btn bg-brand text-white shadow-cta hover:bg-brand-hover disabled:bg-ice-border; }
  .btn-dark     { @apply btn rounded-full bg-navy text-white hover:bg-[#12305A]; }
  .btn-outline  { @apply btn border border-brand bg-white text-brand hover:bg-ice; }
  .btn-danger   { @apply btn border border-status-danger bg-white text-status-danger hover:bg-status-danger-bg; }
  .input        { @apply h-11 w-full rounded-xl border border-line bg-white px-3.5 text-sm placeholder:text-ink-muted focus:border-brand focus:ring-2 focus:ring-brand/25 disabled:bg-canvas; }
  .input-error  { @apply border-status-danger focus:border-status-danger focus:ring-status-danger/25; }
  .label        { @apply mb-1.5 block text-xs font-semibold text-ink; }
  .sidebar      { @apply m-3 flex w-64 flex-col rounded-2xl border border-line bg-white p-4 shadow-card; }
  .nav-item     { @apply flex h-11 items-center gap-3 rounded-xl border border-transparent px-3 text-sm font-medium text-ink-muted transition hover:bg-slate-50 hover:text-ink; }
  .nav-active   { @apply border-ice-border bg-ice font-semibold text-brand; }
  .pill         { @apply inline-flex h-6 items-center rounded-full px-3 text-[11px] font-semibold uppercase tracking-wide; }
  .pill-success { @apply pill bg-status-success-bg text-emerald-700; }
  .pill-warning { @apply pill bg-status-warning-bg text-amber-700; }
  .pill-info    { @apply pill bg-status-info-bg text-blue-700; }
  .pill-danger  { @apply pill bg-status-danger-bg text-red-700; }
  .banner       { @apply flex items-center justify-between gap-6 rounded-2xl border border-ice-border bg-ice p-6; }
  .kpi          { @apply card flex items-center gap-4; }
  .kpi-icon     { @apply grid h-12 w-12 place-items-center rounded-xl bg-ice text-brand; }
  .progress     { @apply h-1.5 w-full rounded-full bg-line; }
  .progress > span { @apply block h-full rounded-full bg-brand; }
}
```

Sidebar Blade (role-aware, tanpa toggle role)
```blade
<aside class="sidebar min-h-[calc(100vh-24px)]">
  <div class="mb-6 flex items-center gap-3">
    <img src="{{ asset('images/logo-pjl.png') }}" alt="CV Putra Jaya Logistik" class="h-10 w-auto"
         onerror="this.replaceWith(Object.assign(document.createElement('div'),{className:'grid h-10 w-10 place-items-center rounded-xl bg-ice font-bold text-brand',textContent:'PJL'}))">
    <div>
      <p class="text-sm font-semibold leading-tight text-navy">Putra Jaya Logistik</p>
      <p class="text-[11px] text-ink-muted">Sistem Operasional</p>
    </div>
  </div>

  <nav class="flex-1 space-y-1">
    @foreach (config('menu.'.auth()->user()->role) as $item)
      <a href="{{ route($item['route']) }}"
         class="nav-item {{ request()->routeIs($item['route'].'*') ? 'nav-active' : '' }}">
        <x-dynamic-component :component="'icon-'.$item['icon']" class="h-5 w-5" />
        <span>{{ $item['label'] }}</span>
      </a>
    @endforeach
  </nav>

  {{-- Kartu bantuan. JANGAN menambahkan toggle/switch role di sini. --}}
  <div class="mt-4 overflow-hidden rounded-2xl border border-line">
    <div class="grid place-items-center bg-ice py-4 text-brand"><x-icon-headset class="h-7 w-7" /></div>
    <div class="p-3">
      <p class="text-sm font-semibold text-navy">Butuh bantuan?</p>
      <p class="mb-3 text-xs text-ink-muted">Tim admin siap membantu kapan saja.</p>
      <a href="#" class="btn w-full bg-ice text-brand">Hubungi Admin</a>
    </div>
  </div>
</aside>
```

---

## 9. Implementasi Flutter `ThemeData` (Mobile)

`pubspec.yaml` (cuplikan)
```yaml
flutter:
  assets:
    - assets/images/logo_pjl.png
dependencies:
  google_fonts: ^6.2.1
```

`lib/core/theme/app_theme.dart`
```dart
import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';

class AppColors {
  static const primary = Color(0xFF2563EB);
  static const primaryHover = Color(0xFF1D4ED8);
  static const primaryPressed = Color(0xFF1E40AF);
  static const navy = Color(0xFF0B1F3A);
  static const ocean = Color(0xFF0284C7);
  static const sky = Color(0xFF38BDF8);
  static const ice = Color(0xFFEFF6FF);
  static const iceBorder = Color(0xFFBFDBFE);
  static const canvas = Color(0xFFF1F5F9);
  static const border = Color(0xFFE2E8F0);
  static const text = Color(0xFF0F172A);
  static const textMuted = Color(0xFF64748B);
  static const success = Color(0xFF10B981);
  static const successBg = Color(0xFFECFDF5);
  static const warning = Color(0xFFF59E0B);
  static const warningBg = Color(0xFFFFFBEB);
  static const info = Color(0xFF2563EB);
  static const infoBg = Color(0xFFEFF6FF);
  static const danger = Color(0xFFEF4444);
  static const dangerBg = Color(0xFFFEF2F2);
}

class AppTheme {
  static ThemeData get light {
    final base = ThemeData(useMaterial3: true, brightness: Brightness.light);
    final tt = GoogleFonts.interTextTheme(base.textTheme)
        .apply(bodyColor: AppColors.text, displayColor: AppColors.text);
    final ib = OutlineInputBorder(
      borderRadius: BorderRadius.circular(12),
      borderSide: const BorderSide(color: AppColors.border),
    );
    return base.copyWith(
      scaffoldBackgroundColor: AppColors.canvas,
      colorScheme: const ColorScheme.light(
        primary: AppColors.primary, onPrimary: Colors.white,
        secondary: AppColors.sky, onSecondary: AppColors.navy,
        tertiary: AppColors.ocean, surface: Colors.white,
        onSurface: AppColors.text, error: AppColors.danger,
        outline: AppColors.border,
      ),
      textTheme: tt.copyWith(
        headlineLarge: tt.headlineLarge?.copyWith(fontSize: 28, height: 36 / 28, fontWeight: FontWeight.w700),
        headlineMedium: tt.headlineMedium?.copyWith(fontSize: 24, height: 32 / 24, fontWeight: FontWeight.w700),
        titleLarge: tt.titleLarge?.copyWith(fontSize: 20, height: 28 / 20, fontWeight: FontWeight.w600),
        titleMedium: tt.titleMedium?.copyWith(fontSize: 16, height: 24 / 16, fontWeight: FontWeight.w600),
        bodyMedium: tt.bodyMedium?.copyWith(fontSize: 14, height: 20 / 14),
        labelSmall: tt.labelSmall?.copyWith(fontSize: 12, height: 16 / 12, fontWeight: FontWeight.w500, color: AppColors.textMuted),
      ),
      appBarTheme: AppBarTheme(
        backgroundColor: AppColors.navy, foregroundColor: Colors.white, elevation: 0,
        titleTextStyle: GoogleFonts.inter(fontSize: 18, fontWeight: FontWeight.w600, color: Colors.white),
      ),
      cardTheme: CardThemeData(
        color: Colors.white, elevation: 0, margin: EdgeInsets.zero,
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: AppColors.border),
        ),
      ),
      elevatedButtonTheme: ElevatedButtonThemeData(
        style: ElevatedButton.styleFrom(
          backgroundColor: AppColors.primary, foregroundColor: Colors.white,
          disabledBackgroundColor: AppColors.iceBorder, disabledForegroundColor: Colors.white,
          minimumSize: const Size.fromHeight(52), elevation: 0,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.w600),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: AppColors.primary, minimumSize: const Size.fromHeight(52),
          side: const BorderSide(color: AppColors.primary),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
          textStyle: GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.w600),
        ),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true, fillColor: Colors.white,
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 16),
        hintStyle: const TextStyle(color: AppColors.textMuted),
        border: ib, enabledBorder: ib,
        focusedBorder: ib.copyWith(borderSide: const BorderSide(color: AppColors.primary, width: 1.6)),
        errorBorder: ib.copyWith(borderSide: const BorderSide(color: AppColors.danger)),
        focusedErrorBorder: ib.copyWith(borderSide: const BorderSide(color: AppColors.danger, width: 1.6)),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: AppColors.ice, selectedColor: AppColors.primary,
        side: const BorderSide(color: AppColors.iceBorder), shape: const StadiumBorder(),
        labelStyle: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w600, color: AppColors.primary),
        secondaryLabelStyle: GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w600, color: Colors.white),
      ),
      bottomNavigationBarTheme: const BottomNavigationBarThemeData(
        backgroundColor: Colors.white, selectedItemColor: AppColors.primary,
        unselectedItemColor: AppColors.textMuted, type: BottomNavigationBarType.fixed,
        showUnselectedLabels: true, elevation: 8,
      ),
      dividerTheme: const DividerThemeData(color: AppColors.border, thickness: 1),
      progressIndicatorTheme: const ProgressIndicatorThemeData(
        color: AppColors.primary, linearTrackColor: AppColors.border, circularTrackColor: AppColors.border,
      ),
      dialogTheme: DialogThemeData(
        backgroundColor: Colors.white,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(16)),
      ),
      snackBarTheme: SnackBarThemeData(
        backgroundColor: AppColors.navy, behavior: SnackBarBehavior.floating,
        contentTextStyle: GoogleFonts.inter(color: Colors.white),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
    );
  }
}
```

Komponen inti
```dart
// Pemakaian logo (dengan fallback)
class PjlLogo extends StatelessWidget {
  const PjlLogo({super.key, this.width = 120});
  final double width;
  @override
  Widget build(BuildContext context) => Image.asset(
        'assets/images/logo_pjl.png',
        width: width,
        errorBuilder: (_, __, ___) => Container(
          width: width, height: width * .5, alignment: Alignment.center,
          decoration: BoxDecoration(color: AppColors.ice, borderRadius: BorderRadius.circular(12)),
          child: const Text('PJL', style: TextStyle(fontWeight: FontWeight.w700, color: AppColors.primary)),
        ),
      );
}

// Badge status
class StatusPill extends StatelessWidget {
  const StatusPill(this.label, this.fg, this.bg, {super.key});
  final String label; final Color fg; final Color bg;
  @override
  Widget build(BuildContext context) => Container(
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 4),
        decoration: BoxDecoration(color: bg, borderRadius: BorderRadius.circular(999)),
        child: Text(label.toUpperCase(),
            style: TextStyle(color: fg, fontSize: 11, fontWeight: FontWeight.w600, letterSpacing: .4)),
      );
}

// Validasi nomor kontainer (manual, tanpa QR)
String? validateContainerNo(String? v) {
  final value = (v ?? '').trim().toUpperCase();
  return RegExp(r'^[A-Z]{4}\d{6,7}$').hasMatch(value)
      ? null
      : 'Format nomor kontainer tidak valid. Contoh: CONT001234';
}
```

---

## 10. Panduan Figma

- Kanvas `#0B1F3A`. Frame mobile 390x844, 15 frame grid 3x5, nama `01 Splash` … `15 Status Armada`.
- Frame web 1440x1024 per role: `Web / Super Admin`, `Web / Admin`, `Web / Mekanik`, plus `Print / Surat Jalan A4`.
- Buat Color Styles (§1), Text Styles (§3), Effect Styles `shadow/card`, `shadow/cta`.
- Komponen: Button (Primary, Dark, Outline, Danger), Input, Pill, KPI Card, Sidebar Item (default, hover, active), Banner, Donut Card, List Row, Bottom Nav, Modal.
- Logo: tempatkan `logo-pjl.png` resmi pada slot §2; ilustrasi truk kontainer untuk Splash, Welcome, Banner, Empty state.

---

## 11. Checklist Kepatuhan

- [ ] Tidak ada warna oranye/cokelat.
- [ ] Tidak ada QR Code, ikon scan, atau ilustrasi QR.
- [ ] Sidebar tanpa toggle role di pojok kiri bawah.
- [ ] Logo resmi PJL tampil di sidebar, Login, Splash/Welcome, kop Surat Jalan & Invoice.
- [ ] Admin tidak melihat Persetujuan Akun & Maintenance; Mekanik tidak melihat DO, Customer, Invoice.
- [ ] Modal "Menunggu Persetujuan Super Admin" muncul untuk akun `pending`.
- [ ] Unit `terkunci_servis` tidak muncul di dropdown Form DO.
- [ ] `foto_profil` diunggah Admin dan tampil di Beranda & Profil Mobile.
- [ ] 3 foto wajib sebelum DO diselesaikan; Auto-GPS aktif sejak Mulai Perjalanan.
- [ ] Surat Jalan PDF memuat semua field & 3 kolom tanda tangan.
- [ ] 15 layar mobile sesuai urutan grid 3x5 (§6).
- [ ] Font Inter di web dan mobile.
