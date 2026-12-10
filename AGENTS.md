# AGENTS.md — Instruksi Otomatis untuk OpenAI Codex
## CV Putra Jaya Logistik (PJL)

> Berkas ini dibaca Codex di setiap sesi. Patuhi seluruh aturan. Jika permintaan pengguna bertentangan dengan "Larangan Keras" (§5), **jangan** implementasikan dan jelaskan alasannya secara singkat.
> Bila dokumen di `docs/` bertentangan satu sama lain, urutan prioritas: **`AGENTS.md` > `docs/PRD.md` > `docs/DATABASE.md` > `docs/API_CONTRACT.md` > `docs/design.md` > `docs/TASKS.md`**.

---

## 1. Ringkasan Proyek

Sistem operasional perusahaan logistik kontainer **CV Putra Jaya Logistik (PJL)**:
- **Web + REST API** — satu proyek **Laravel** di `backend-api/` (halaman web Blade + Tailwind untuk Super Admin, Admin Operasional, Mekanik; REST API Sanctum untuk aplikasi supir; PDF; MySQL).
- **Mobile** — proyek **Flutter** di `mobile-app/`, khusus Supir (15 layar).

Server lokal: **XAMPP** (hanya MySQL yang dipakai) dan `php artisan serve`.

---

## 2. Lokasi Dokumen Acuan

Semua dokumen acuan ada di folder **`docs/`**. Baca sebelum bekerja.

| File | Isi |
|---|---|
| `docs/PRD.md` | Kebutuhan produk, RBAC, aturan bisnis, alur, skenario error (acuan utama) |
| `docs/design.md` | Palet Biru Korporat, Inter, layout Web 3 role, Surat Jalan PDF, 15 layar mobile |
| `docs/DATABASE.md` | Skema MySQL, ENUM baku, migrations, seeder, Auto-Lock |
| `docs/API_CONTRACT.md` | REST API Sanctum ↔ Flutter |
| `docs/TASKS.md` | Checklist fase pengerjaan |

**Penting — penyesuaian nama folder.** Dokumen di `docs/` yang ditulis lebih awal menyebut `web-laravel/` dan `mobile-flutter/`. Baca sebagai berikut:
| Tertulis di dokumen | Gunakan |
|---|---|
| `web-laravel/` | **`backend-api/`** |
| `mobile-flutter/` | **`mobile-app/`** |
| (tidak ada) `frontend-web/` | **Jangan dibuat.** Web adalah bagian dari `backend-api/` |

---

## 3. Struktur Monorepo

```
container-logistics/                 (root; jalankan Codex dari sini)
├── AGENTS.md
├── README.md
├── docs/                            (PRD, design, DATABASE, API_CONTRACT, TASKS)
├── _archive/                        (sisa proyek lama; DILARANG diedit/dibaca sebagai acuan)
├── backend-api/                     (Laravel: Web + API + PDF + MySQL)
│   ├── app/
│   │   ├── Enums/
│   │   ├── Http/Controllers/        (Web/, Api/Driver/)
│   │   ├── Http/Middleware/         (EnsureRole, EnsureAccountActive)
│   │   ├── Http/Requests/ Http/Resources/
│   │   ├── Models/ Observers/ Policies/ Services/
│   ├── config/menu.php
│   ├── database/migrations/ database/seeders/
│   ├── public/images/logo-pjl.png   (logo resmi, disediakan pemilik)
│   ├── resources/css/app.css  resources/js/
│   ├── resources/views/             (layouts, components, pages, pdf/)
│   └── routes/ (web.php, api.php)
└── mobile-app/                      (Flutter: Supir)
    ├── assets/images/logo_pjl.png   (logo resmi, disediakan pemilik)
    ├── lib/core/ (theme, network, widgets, utils)
    ├── lib/features/ (auth, home, orders, tracking, history, notifications, profile, fleet)
    └── pubspec.yaml
```

Aturan monorepo:
1. Perintah Laravel/Composer/NPM hanya di `backend-api/`; perintah Flutter hanya di `mobile-app/`.
2. **Jangan** membuat proyek Laravel baru, `frontend-web/`, atau framework frontend terpisah (React/Vue/Next). `backend-api/` adalah proyek Laravel yang sudah ada dan wajib dipakai.
3. `backend-api/` adalah **satu-satunya** komponen yang terhubung ke MySQL. `mobile-app/` hanya memanggil REST API.
4. Perubahan kontrak API wajib memperbarui `docs/API_CONTRACT.md`; perubahan skema wajib berupa **migration baru** (jangan edit migration lama yang sudah dijalankan) dan memperbarui `docs/DATABASE.md`.
5. Satu fitur = satu commit kecil dengan pesan yang jelas.
6. Folder `_archive/` hanya arsip; jangan impor kode darinya.

---

## 4. Stack & Versi

| Bagian | Teknologi |
|---|---|
| Web | PHP 8.2+, Laravel 11+, Blade (+ Alpine.js opsional), Tailwind CSS, Vite |
| Database | MySQL/MariaDB (XAMPP), DB `pjl_logistik` |
| Auth Web | Session + middleware role |
| Auth API | Laravel Sanctum (Bearer) |
| PDF | `barryvdh/laravel-dompdf` |
| Peta Web | Leaflet + OpenStreetMap (tanpa API key) |
| Mobile | Flutter stable, `dio`, `flutter_secure_storage`, `geolocator`, `image_picker`, `flutter_map`, `google_fonts`, Riverpod atau Provider, `intl` |
| Font | **Inter** (Web & Mobile) |

Menjalankan lokal:
```powershell
# Web + API (dari backend-api/)
php artisan serve --host=0.0.0.0 --port=8000
npm run dev

# Mobile (dari mobile-app/)
flutter run --dart-define=API_BASE=http://<IP-LAN-PC>:8000/api
# Emulator Android: http://10.0.2.2:8000/api
```

---

## 5. LARANGAN KERAS (Tidak Boleh Dilanggar)

### 5.1 ZERO QR CODE
- Dilarang membuat/menambah fitur, ikon, tombol, paket (`qr_flutter`, `mobile_scanner`, `simplesoftwareio/simple-qrcode`, dll.), ilustrasi, atau kolom database terkait QR/barcode/scan.
- Nomor kontainer **hanya input teks manual** (contoh `CONT001234`, `TCNU8717061`), validasi `^[A-Z]{4}\d{6,7}$`, otomatis huruf kapital.
- Surat Jalan dan Invoice PDF **tidak** memuat QR Code/barcode.

### 5.2 Wajib ACC Super Admin
- Setiap akun baru (`admin`, `mekanik`, `supir`) yang mendaftar dan membuat password tersimpan `status = 'pending'`. Pendaftaran tidak dapat menghasilkan `super_admin`.
- Akun supir yang dibuat Admin di Master Supir juga `pending` sampai di-ACC; hanya akun yang dibuat Super Admin yang langsung `active`.
- Akun `pending`/`rejected` **tidak boleh** memperoleh sesi/token:
  - Web: modal/halaman peringatan **"Menunggu Persetujuan Super Admin"**.
  - API: HTTP 403 `{"status":"pending_approval","message":"Menunggu Persetujuan Super Admin"}`.
- **Hanya `super_admin`** yang boleh mengubah status menjadi `active`/`rejected` dan mengisi `approved_by`/`approved_at`.
- Seeder membuat satu `super_admin` aktif sebagai akun awal.

### 5.3 RBAC Ketat 4 Role
Nilai `users.role`: `super_admin`, `admin`, `mekanik`, `supir`.

| Role | Platform | Akses |
|---|---|---|
| `super_admin` | Web | Semua modul + Persetujuan Akun + Maintenance & Bengkel + Manajemen Pengguna |
| `admin` | Web | **Hanya** Dashboard, Delivery Order (+Surat Jalan), Live GPS & Verifikasi 3 Foto, Master Supir, Master Unit, Master Customer, Invoice. **Dilarang** Persetujuan Akun & CRUD Maintenance |
| `mekanik` | Web | **Hanya** Ringkasan Bengkel, Transaksi Maintenance, Status Armada & Kunci Unit, Riwayat Servis & Sparepart. **Dilarang** DO, Customer, Invoice |
| `supir` | Mobile (API) | Hanya `/api/driver/*` untuk DO miliknya |

Penegakan wajib **empat lapis**: (1) menu tidak dirender via `config/menu.php`, (2) middleware `role:` pada grup route, (3) policy/kepemilikan di controller, (4) feature test yang membuktikan 403. Token Sanctum supir tidak berlaku di route Web.

### 5.4 Auto-Lock Unit Bengkel
- Saat servis disimpan (`maintenances` dibuat): `units.status = 'terkunci_servis'` (Observer/Service, dalam DB transaction).
- Unit `terkunci_servis` **tidak muncul** di dropdown unit form DO dan ditolak validasi server (`Rule::exists('units','id')->where('status','tersedia')`).
- Unit kembali `tersedia` **hanya** saat servis ditandai `selesai` oleh Mekanik/Super Admin.
- Servis ditolak untuk unit `dalam_perjalanan`; hanya satu servis `sedang_servis` per unit.
- Bila ada DO `siap_berangkat` yang memakai unit yang baru dikunci: tampilkan peringatan ke Admin dan blokir `start` oleh supir (409).
- `admin` tidak boleh mengubah status `terkunci_servis` lewat Master Unit.

### 5.5 Aturan Operasional Lainnya
- **3 bukti customer wajib** per DO (`foto_kontainer`, `foto_segel`, `surat_jalan_ttd`) setelah CP4 dan sebelum CP5. CP1 otomatis saat start; CP2–CP6 berurutan; unit baru tersedia setelah CP6. Endpoint `complete` menolak (409) sebelum CP6.
- **Auto-GPS Live** dimulai saat `start` (10–15 dtk), tanpa tombol kirim lokasi manual; berhenti saat DO bukan `dalam_perjalanan`.
- Satu supir hanya boleh punya **satu DO `dalam_perjalanan`**.
- **`foto_profil` supir hanya diunggah Admin/Super Admin** di Master Supir; disajikan sebagai URL absolut di `GET /api/driver/profile`; aplikasi supir **tidak** punya fitur ubah foto.
- API supir **tidak** mengirim tarif/data finansial.
- **Sidebar Web bersih:** dilarang toggle/switch role di pojok kiri bawah.
- Password selalu di-hash; jangan pernah dikembalikan di respons.

---

## 6. Aset Logo Resmi PJL

| Platform | Path | Pemakaian |
|---|---|---|
| Web | `backend-api/public/images/logo-pjl.png` | Sidebar, halaman Login, kop Surat Jalan PDF, kop Invoice PDF |
| Mobile | `mobile-app/assets/images/logo_pjl.png` | Splash, Welcome |

1. **Gunakan file logo yang disediakan pemilik.** Dilarang membuat, menggambar ulang, atau memodifikasi logo.
2. Bila file belum ada: **jangan** membuat file `.png` palsu. Tampilkan fallback UI (kotak `#EFF6FF` bertuliskan "PJL"), jangan error, dan beri tahu pengguna agar menaruh file logo.
3. Web: `asset('images/logo-pjl.png')`. PDF (DomPDF): `public_path('images/logo-pjl.png')` atau data URI base64.
4. Flutter: daftarkan di `pubspec.yaml` → `flutter: assets:`; `Image.asset` dengan `errorBuilder`.

---

## 7. Aturan UI/UX (ringkas — detail di `docs/design.md`)

- Light-mode **Biru Korporat**: `#2563EB` (hover `#1D4ED8`), navy `#0B1F3A`, sky `#0284C7`/`#38BDF8`, ice `#EFF6FF` (border `#BFDBFE`), kanvas `#F1F5F9`/`#F8FAFC`, kartu `#FFFFFF` `rounded-2xl`, border `#E2E8F0`.
- Status: aktif/selesai `#10B981`, pending `#F59E0B`, dalam perjalanan `#2563EB`, terkunci `#EF4444`.
- **Dilarang oranye/cokelat.** Semua warna dari token (`tailwind.config.js`, `AppColors`).
- Font **Inter**; bahasa antarmuka **Bahasa Indonesia**.
- Web: 4 KPI pastel + mini bar chart, banner ber-ilustrasi **truk kontainer**, donut chart, list ber-badge pill, sidebar putih dengan pill aktif.
- Mobile: 15 layar, acuan 390x844.
- Surat Jalan PDF: kop logo, Nomor DO, Tanggal Kirim, Tujuan Customer, Nomor Kontainer, Ukuran, Nomor Segel, Nomor NPE, Nopol, Supir, 3 kolom TTD (Hormat Kami/Admin, Supir, Penerima); **tanpa tarif, tanpa QR**.

---

## 8. Konvensi Kode

### Laravel (`backend-api/`)
- Controller tipis; logika bisnis di `app/Services`.
- Validasi lewat `FormRequest`; `JsonResource` untuk API sesuai `docs/API_CONTRACT.md`.
- Enum PHP di `App\Enums` untuk ENUM baku di `docs/DATABASE.md`.
- `DB::transaction` untuk operasi multi-tabel (start/complete DO, servis, approval).
- Penomoran: `DO-YYYY-NNNN`, `INV-YYYY-NNNN`, `SRV-YYYY-NNNN` (aman dari balapan data).
- Upload ke disk `public`; `php artisan storage:link`.
- Eager loading untuk mencegah N+1. Nama tabel/kolom persis seperti `docs/DATABASE.md`.
- Pesan validasi/error dalam Bahasa Indonesia.

### Flutter (`mobile-app/`)
- Arsitektur per fitur; semua warna/teks lewat `AppTheme`/`AppColors`.
- Token di `flutter_secure_storage`; interceptor Dio untuk Bearer dan 401.
- Login 403 `pending_approval` → modal "Menunggu Persetujuan Super Admin".
- Auto-GPS dengan antrean offline; foto diantrekan bila gagal unggah.
- Format lokal Indonesia (`intl`, `id_ID`, `Rp 1.250.000`).

---

## 9. Alur Kerja Codex

1. Baca `AGENTS.md`, lalu dokumen relevan di `docs/`.
2. Ambil tugas berikutnya dari `docs/TASKS.md` secara berurutan. **Jangan lompat fase** dan **berhenti di akhir fase yang diminta**.
3. Buat perubahan kecil dan verifikasi:
   - `backend-api/`: `php artisan migrate:fresh --seed`, `php artisan test`, `npm run build`.
   - `mobile-app/`: `flutter pub get`, `flutter analyze`, `flutter test`.
4. Centang `[x]` di `docs/TASKS.md` hanya setelah verifikasi berhasil.
5. Bila instruksi ambigu atau bertentangan dengan §5, tanyakan/jelaskan sebelum menulis kode.
6. Jangan menambah dependensi besar atau mengganti stack tanpa persetujuan.
7. Jangan menjalankan perintah destruktif (`rm -rf`, force push, menghapus tabel produksi) tanpa konfirmasi. `migrate:fresh` hanya di lingkungan lokal.
8. Jangan mengubah `.env` yang berisi rahasia ke repositori; gunakan `.env.example`.

---

## 10. Definition of Done (per fitur)

- [ ] Sesuai `docs/PRD.md`, `docs/design.md`, `docs/DATABASE.md`, `docs/API_CONTRACT.md`.
- [ ] Tidak melanggar Larangan Keras (§5).
- [ ] RBAC teruji (menu + route + policy + test 403).
- [ ] Validasi & pesan error Bahasa Indonesia.
- [ ] State loading/empty/error tersedia.
- [ ] Logo PJL dipakai sesuai §6 tanpa dimodifikasi.
- [ ] Build/test lulus.
