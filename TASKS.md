# TASKS.md — Checklist Vibe Coding Bertahap
## CV Putra Jaya Logistik (PJL)

> Kerjakan **berurutan per fase**. Centang `[x]` hanya setelah diverifikasi. **Berhenti di akhir fase yang diminta.**
> Acuan: `AGENTS.md` (root) dan `PRD.md`, `design.md`, `DATABASE.md`, `API_CONTRACT.md`.
> Folder kerja: Web + API di **`backend-api/`**, Mobile di **`mobile-app/`**. Dokumen lama yang menyebut `web-laravel/`/`mobile-flutter/` dibaca sebagai `backend-api/`/`mobile-app/`.

---

## FASE 0 — Persiapan Lingkungan & Folder (dikerjakan manual oleh pemilik)

- [ ] XAMPP terpasang; **MySQL** dinyalakan dari XAMPP Control Panel (Apache tidak wajib).
- [ ] PHP ≥ 8.2 (`php -v`), Composer, Node.js LTS, Git, Flutter SDK + Android Studio/emulator terpasang.
- [x] Database lokal `db_container_logistics` tersedia dan koneksi MySQL terverifikasi.
- [ ] Hapus `container-logistics/app` dan `frontend-web` (kosong); pindahkan sisa lama ke `_archive/`.
- [ ] Buat `docs/` dan isi: `PRD.md`, `design.md`, `DATABASE.md`, `API_CONTRACT.md`, `TASKS.md`.
- [ ] Taruh `AGENTS.md` di root `container-logistics/`.
- [ ] Siapkan file logo resmi: `backend-api/public/images/logo-pjl.png` dan `mobile-app/assets/images/logo_pjl.png`.
- [ ] `git init` di root; buat `.gitignore` root (abaikan `_archive/`, `.env`, `vendor/`, `node_modules/`, build Flutter).
- [ ] Buka Codex dari folder **root** `container-logistics/`.

---

## FASE 1 — Fondasi Laravel (`backend-api/`), MySQL, Migrasi, Seeder

### 1.1 Cek & Bersihkan Proyek Laravel yang Ada
- [x] Jalankan `artisan --version` dan `route:list` dengan PHP CLI `-n`; Laravel 12 dan rute terdaftar.
- [ ] Periksa `app/Models`, `app/Http/Controllers`, `database/migrations`; jika berisi kode lama, **laporkan dulu ke pemilik** (jangan hapus tanpa konfirmasi).
- [x] `.env` memakai MySQL `db_container_logistics`; `.env.example` memakai database sama, runtime UTC, dan timezone bisnis Jakarta.
- [x] `public/storage` terhubung ke `storage/app/public`; folder `drivers/` dan `do-photos/` tersedia.

### 1.2 Dependensi
- [ ] Tailwind CSS + `@tailwindcss/forms` + Vite; salin `tailwind.config.js` & `app.css` dari `design.md` §8 (token Biru Korporat, Inter).
- [ ] Laravel Sanctum (`php artisan install:api`).
- [ ] `barryvdh/laravel-dompdf`.
- [x] Verifikasi `npm.cmd run build` berhasil.

### 1.3 Migrasi (sesuai `DATABASE.md` §5)
- [x] Migration aditif `users` memetakan role lama ke 4 role dan mengaktifkan status akun; ENUM diterapkan.
- [x] `drivers` (termasuk `foto_profil`, `status_tugas`).
- [x] `units` (status `tersedia|dalam_perjalanan|terkunci_servis`).
- [x] `customers`.
- [x] `delivery_orders` (`nomor_kontainer` nullable manual, `nomor_npe`, `nomor_segel`, tarif, status, waktu GPS, `created_by`).
- [x] `do_photos` (unik `delivery_order_id + tahap_foto`; status `menunggu|terverifikasi|ditolak` dan `catatan_penolakan`; migration aditif sudah diterapkan).
- [x] `gps_logs`.
- [x] `maintenances` dan `maintenance_details`.
- [x] `invoices`.
- [x] Tabel pendukung: `notifications`, `personal_access_tokens`, `password_reset_tokens`, dan tabel audit.
- [x] Enum PHP: `Role`, `AccountStatus`, `UnitStatus`, `DoStatus`, `PhotoStage`, `MaintenanceStatus`, `ItemCategory`, `PaymentStatus`.
- [x] Model + relasi + casts sesuai ERD `DATABASE.md` §2.
- [x] `MaintenanceObserver` (Auto-Lock) didaftarkan di `AppServiceProvider` dan teruji.

### 1.4 Seeder (sesuai `DATABASE.md` §7)
- [x] `UserSeeder`: super_admin aktif, admin, mekanik, 2 supir aktif, 1 supir `pending`.
- [x] `DriverSeeder`, `UnitSeeder`, `CustomerSeeder`.
- [x] `DeliveryOrderSeeder` (+ `do_photos` dan `gps_logs` sampel; seeder idempoten, file demo diberi watermark).
- [x] `MaintenanceSeeder` (+ detail; unit PJL-04 terkunci via observer).
- [x] `InvoiceSeeder`.
- [x] Verifikasi migration bertahap dan seeder idempoten pada `db_container_logistics` tanpa `migrate:fresh`.
- [x] Verifikasi skema/data pada MySQL lokal (ENUM, FK, indeks unik).

---

## FASE 2 — Autentikasi, Registrasi & ACC Super Admin

### 2.1 Login & Registrasi Web
- [x] Halaman Login (logo PJL/fallback, email/password, tema biru sesuai `design.md`).
- [x] **Halaman Daftar Akun Web** untuk calon `admin` dan `mekanik` (nama, email, no. HP, buat password + konfirmasi); status otomatis `pending`; role `super_admin` tidak dapat dipilih.
- [x] Middleware `EnsureActiveUser`: menolak akun `pending`/`rejected` dan akun nonaktif.
- [x] Peringatan Web untuk akun pending/rejected menampilkan pesan persetujuan/penolakan.
- [x] Logout; throttle login (5/menit per IP+email).
- [x] Redirect per role ke Dashboard atau Ringkasan Bengkel.
- [x] Paksa ganti password Super Admin awal pada login pertama.

### 2.2 RBAC
- [x] Middleware `EnsureRole`.
- [x] `config/menu.php` per role sesuai `design.md` §4.3.
- [x] Grup route per role (lihat `AGENTS.md` §5.3).
- [x] Feature test: Admin mendapat 403 pada Persetujuan Akun & Maintenance.
- [x] Feature test: Mekanik mendapat 403 pada DO, Customer, Invoice, dan Live GPS.
- [x] Feature test: akun pending/rejected tidak bisa login Web.
- [x] Feature test: token supir tidak bisa mengakses route Web.

### 2.3 Persetujuan Akun (Super Admin)
- [x] Halaman `Persetujuan Akun`: tab Menunggu / Disetujui / Ditolak.
- [x] Aksi Setujui/Tolak: status, approver, waktu, dan notifikasi diuji.
- [x] Badge jumlah `pending` pada sidebar dan dashboard Super Admin.
- [x] Manajemen Pengguna: buat akun oleh Super Admin (langsung `active`), nonaktifkan akun, reset password.
- [x] Notifikasi `account_approved` terkirim setelah approval.
- [x] Test: hanya `super_admin` dapat mengubah status akun.

---

## FASE 3 — Web Dashboard 3 Role (Blade + Tailwind di `backend-api/`)

### 3.1 Layout & Komponen Dasar
- [x] Layout `app.blade.php`: sidebar putih bersih **tanpa toggle role**, topbar, kanvas `#F8FAFC`.
- [x] Sidebar: logo PJL/fallback + nama, menu role-aware, pill aktif `#EFF6FF`, kartu bantuan.
- [x] Komponen UI bersama (DOM helper di `resources/js/operations.js` dalam shell Blade): `kpi-card` (mini bar chart), `banner`, `donut-card`, `list-row` + `pill`, `data-table`, `modal`, `toast`, `empty-state`, `form-input`, `upload-dropzone`.
- [x] Ilustrasi truk kontainer SVG inline biru/navy - **tanpa QR**.

### 3.2 Dashboard
- [x] Dashboard Super Admin & Admin: 4 KPI, banner, donut status DO, DO terbaru, top supir.
- [x] Ringkasan Bengkel (Mekanik & Super Admin): KPI bengkel, donut status armada, servis terbaru.
- [x] Filter tanggal `Hari ini` dan rentang donut.

### 3.3 Master Data
- [x] Master Supir: CRUD + akun user (status `pending` bila dibuat Admin; `active` bila dibuat Super Admin), **upload `foto_profil`** (JPG/PNG ≤ 2 MB, crop persegi), `status_tugas`, badge SIM < 30 hari.
- [x] Supir dengan DO aktif tidak dapat dihapus.
- [x] Master Unit: CRUD, badge status; Admin tidak bisa mengubah `terkunci_servis`.
- [x] Master Customer: CRUD; customer ber-DO/invoice tidak dapat dihapus.
- [x] Pencarian, filter, paginasi, konfirmasi hapus.

### 3.4 Delivery Order
- [x] Penomoran otomatis `DO-YYYY-NNNN`.
- [x] Form DO: Customer, Supir, **Unit (hanya `tersedia`)**, Ukuran `20ft/40ft`, Nomor Segel, **Nomor NPE**, Catatan Muatan, Depo Asal, Tujuan, Tanggal Muat, Tarif; nomor kontainer **input manual** dengan validasi regex.
- [x] Validasi server: unit harus `tersedia`; supir `active`, bukan `nonaktif`, tidak sedang `bertugas`.
- [x] Daftar DO (filter status/tanggal/customer/supir, cari nomor DO/kontainer) + detail DO.
- [x] Ubah/batalkan DO (alasan wajib) hanya saat `siap_berangkat`.
- [x] Peringatan di Admin: daftar DO `siap_berangkat` yang unitnya terlanjur terkunci servis.
- [x] Notifikasi `do_assigned` ke supir.

### 3.5 Cetak Surat Jalan (PDF)
- [x] View `pdf/waybill.blade.php` A4 sesuai `design.md` §5.
- [x] Kop: logo (`public_path`) + "CV Putra Jaya Logistik" + alamat/telepon dari konfigurasi perusahaan; fallback logo/kontak bila belum diatur.
- [x] Isi: Nomor DO, Tanggal Kirim, Tujuan Customer, Nomor Kontainer, Ukuran, Nomor Segel, Nomor NPE, Nopol, Supir, Depo Asal, Catatan (kosong `-`).
- [x] 3 kolom TTD: **Hormat Kami/Admin**, **Supir**, **Penerima**.
- [x] Tanpa tarif dan tanpa QR/barcode; nama file `SuratJalan_{nomor_do}.pdf`.
- [x] Peringatan `Nomor kontainer belum diisi` bila kosong (tetap bisa dicetak sebagai draf).

### 3.6 Live GPS & Verifikasi 3 Foto
- [x] Halaman Live GPS: peta Leaflet, marker truk per DO `dalam_perjalanan`, polling 10–15 dtk.
- [x] Panel DO aktif: supir, nopol, nomor DO, kecepatan, update terakhir; klik → polyline rute.
- [x] Indikator `Tidak ada sinyal` bila update terakhir > 2 menit.
- [x] Timeline 3 foto (`ambil_depo`, `tiba_tujuan`, `kembali_depo`) dengan waktu & koordinat.
- [x] Aksi `Verifikasi` foto (`verified_by`, `verified_at`) + notifikasi `photo_verified`.
- [x] Aksi `Tolak Foto` + alasan; notifikasi `photo_rejected`, supir dapat unggah ulang tahap itu.
- [x] Status `Terverifikasi Penuh` bila ketiga foto terverifikasi; riwayat DO selesai dengan galeri foto.

### 3.7 Invoice
- [x] Penomoran `INV-YYYY-NNNN`; buat dari DO selesai (satu DO = satu invoice); tolak untuk DO belum selesai.
- [x] Daftar & detail invoice; badge `LUNAS`/`BELUM DIBAYAR`; indikator merah jatuh tempo; ubah status pembayaran.
- [x] Peringatan bila DO belum Terverifikasi Penuh.
- [x] Cetak Invoice PDF berkop logo/fallback PJL (tanpa QR).

### 3.8 Panel Mekanik & Auto-Lock
- [x] Ringkasan Bengkel.
- [x] Transaksi Maintenance: unit, keluhan, tanggal masuk, item `sparepart`/`jasa`, qty, harga, subtotal & total otomatis.
- [x] **Auto-Lock:** simpan servis → unit `terkunci_servis` (Observer + transaction).
- [x] Guard: tolak servis untuk unit `dalam_perjalanan` dan untuk unit yang sudah punya servis aktif.
- [x] Status Armada & Kunci Unit: kartu unit, gembok merah, tombol `Tandai Servis Selesai` → servis selesai, unit `tersedia`.
- [x] Riwayat Servis & Sparepart: tabel + filter unit/tanggal/kategori.
- [x] Mekanik hanya melihat data unit/servis (tanpa DO/customer/invoice).
- [x] Test: unit terkunci tidak muncul di dropdown DO dan ditolak server.
- [x] Test: tandai selesai membuka kunci dan unit muncul kembali.
- [x] Super Admin mengakses seluruh menu bengkel.

### 3.9 Penyempurnaan Web
- [x] Responsif (drawer < 1024 px; tabel memakai scroll horizontal di layar ponsel).
- [x] State loading/empty/error konsisten.
- [x] Notifikasi lonceng Web (Super Admin: akun `pending`; Admin: foto baru/DO selesai).
- [x] Audit visual: palet Biru Korporat, status kontras, tanpa warna dekoratif oranye/cokelat.

---

## FASE 4 — REST API Laravel Sanctum (di `backend-api/`)

### 4.1 Fondasi
- [ ] `routes/api.php` prefix `driver` (lihat `API_CONTRACT.md` §6).
- [ ] Format respons seragam (`status`, `message`, `data`, `errors`, `meta`); handler exception JSON.
- [ ] `JsonResource`: `UserResource`, `DriverResource`, `DeliveryOrderResource`, `PhotoResource`, `UnitResource`.
- [ ] Rate limit (login 5/menit; lainnya 60/menit).

### 4.2 Auth
- [x] `POST /api/driver/register` (status `pending`, tanpa token).
- [ ] `POST /api/driver/login` (403 `pending_approval` JSON persis; 403 `rejected`; 401 salah kredensial; 403 bukan supir).
- [ ] `POST /api/driver/logout`.
- [x] `GET /api/driver/profile` (URL absolut `foto_profil` dari Admin).
- [ ] `POST /api/driver/forgot-password` dan `reset-password`.

### 4.3 DO & Foto
- [x] `GET /api/driver/orders` (filter status/search, paginasi; tanpa tarif).
- [x] `GET /api/driver/orders/{id}` (cek kepemilikan).
- [x] `POST /api/driver/orders/{id}/start` (nomor kontainer manual + regex; tolak bila unit terkunci / supir sudah punya DO aktif; ubah status DO, unit, supir; simpan GPS pertama).
- [x] `POST /api/driver/orders/{id}/upload-photo` (multipart, enum tahap, kompres 1600 px, unggah ulang foto ditolak, 409 bila sudah terverifikasi).
- [x] Endpoint review foto `GET /api/v1/delivery-orders/{id}/photos`, `verify`, dan `reject`; role admin diuji, notifikasi driver terkirim.
- [x] `POST /api/driver/orders/{id}/complete` (422 + `missing` bila foto < 3; unit `tersedia`, supir `standby`).

### 4.4 GPS, Unit, Notifikasi
- [ ] `POST /api/driver/gps-logs` (tunggal + batch `points[]`; 409 bila DO tidak aktif).
- [ ] `GET /api/driver/unit-status` (unit + servis aktif + 3 riwayat; tanpa biaya servis).
- [ ] `GET /api/driver/notifications` + `read` + `read-all`.
- [ ] Pembangkit notifikasi: `do_assigned`, `account_approved`, `photo_verified`, `photo_rejected`, `sim_expiring`, `unit_locked`.
- [ ] (Opsional) Artisan command + scheduler: hapus/arsipkan `gps_logs` > 90 hari.

### 4.5 Pengujian API
- [ ] Feature test seluruh endpoint (checklist `API_CONTRACT.md` §8).
- [ ] Uji akses silang: supir A tidak bisa mengakses DO supir B.
- [ ] Uji dengan Postman/Insomnia memakai akun seeder.
- [ ] Pastikan API dapat diakses dari ponsel via IP LAN (`php artisan serve --host=0.0.0.0 --port=8000`; izinkan port 8000 di Windows Firewall).

---

## FASE 5 — Aplikasi Mobile Supir Flutter (`mobile-app/`, 15 Layar)

### 5.1 Setup
- [x] `flutter create` di `mobile-app/` (nama "PJL Supir").
- [x] Dependensi: `dio`, `flutter_secure_storage`, `google_fonts`, `geolocator`, `image_picker`, `flutter_map` + `latlong2`, `intl`, Riverpod/Provider, `cached_network_image`, `connectivity_plus`, `shared_preferences`.
- [x] Daftarkan `assets/images/logo_pjl.png` di `pubspec.yaml` (fallback "PJL").
- [x] `AppColors` + `AppTheme.light` dari `design.md` §9.
- [x] `ApiClient` (Dio, base URL via `--dart-define=API_BASE`, interceptor Bearer, 401 → Login).
- [x] Izin Android: lokasi (foreground + background), kamera, internet.
- [x] Router + `AuthGate`.
- [x] Widget bersama: `PjlLogo`, `StatusPill`, `PrimaryButton`, `SectionHeader`, `EmptyState`, `ErrorBanner`, `PendingApprovalDialog`.

### 5.2 Autentikasi (Baris 1)
- [x] 1. **Splash** (gradien biru→navy, logo, AuthGate).
- [x] 2. **Welcome** (ilustrasi truk kontainer, Masuk / Daftar Akun Baru, tanpa login sosial).
- [x] 3. **Login** (+ modal "Menunggu Persetujuan Super Admin"; pesan `rejected`).
- [x] 4. **Daftar Akun & Buat Password** (status `pending`).
- [x] 5. **Reset Password**.

### 5.3 Operasional (Baris 2)
- [x] 6. **Beranda Supir** (foto profil sinkron dari Admin + fallback inisial, DO aktif, ringkasan).
- [x] 7. **Daftar Penugasan DO**.
- [x] 8. **Detail DO** (**nomor kontainer manual, tanpa QR**, validasi regex, `Mulai Perjalanan` → izin lokasi → Auto-GPS).
- [x] 9. **Unggah 3 Foto Bukti Wajib** (`Selesaikan DO` disabled sampai lengkap).
- [x] 10. **Live GPS Tracking**.

### 5.4 Pendukung (Baris 3)
- [x] 11. **Riwayat Pengiriman**.
- [x] 12. **Detail Riwayat Terverifikasi** (timeline 3 foto + "Terverifikasi oleh {Admin}").
- [x] 13. **Notifikasi**.
- [x] 14. **Profil Supir** (foto read-only; tanpa tombol ubah foto).
- [x] 15. **Status Armada** (banner bila `terkunci_servis`).

### 5.5 Layanan Latar & Ketahanan
- [x] Foreground service Auto-GPS (interval dari respons `start`).
- [x] Antrean offline GPS & foto; kirim ulang otomatis (batch `points[]`).
- [x] Hentikan GPS otomatis saat DO `selesai` atau API 409.
- [x] Dialog izin lokasi ditolak + arahan ke pengaturan.
- [x] Bottom nav: Beranda · Penugasan · Riwayat · Notifikasi · Profil.

### 5.6 QA & Rilis
- [x] `flutter analyze` dan `flutter test` lulus.
- [ ] Uji end-to-end: daftar → ACC Super Admin (Web) → login → terima DO → mulai (kontainer manual) → 3 foto → selesai → Admin verifikasi di Web → muncul di Riwayat Terverifikasi.
- [ ] Uji Auto-Lock: Mekanik input servis → unit hilang dari dropdown DO → Status Armada supir menampilkan banner → servis selesai → unit kembali tersedia.
- [ ] Audit visual: 15 layar sesuai grid 3x5, Biru Korporat, tanpa oranye/cokelat, tanpa QR.
- [x] `flutter build apk --release` berhasil.
- [ ] Uji APK pada perangkat nyata.

---

## FASE PENUTUP — Verifikasi Akhir

- [ ] Semua "Definition of Done" `AGENTS.md` §10 terpenuhi.
- [x] Tidak ada paket/kode/ikon QR di kedua proyek (`grep -ri "qr"` bersih).
- [ ] Tidak ada toggle role di sidebar Web.
- [ ] Logo PJL tampil di sidebar, Login, Splash/Welcome, Surat Jalan PDF, Invoice PDF.
- [ ] Seluruh akun baru `pending` sampai di-ACC Super Admin.
- [ ] `DATABASE.md` dan `API_CONTRACT.md` sinkron dengan implementasi akhir.
- [x] `README.md` di root berisi panduan menjalankan: XAMPP MySQL, `.env`, migrate/seed, `php artisan serve`, `npm run dev`, `flutter run --dart-define=API_BASE=...`.
