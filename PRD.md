# PRD.md — Product Requirements Document
## Sistem Operasional CV Putra Jaya Logistik (PJL)

| Item | Keterangan |
|---|---|
| Nama produk | Sistem Operasional PJL (Web + Mobile Supir) |
| Pemilik produk | CV Putra Jaya Logistik |
| Platform Web | Laravel + Tailwind CSS + MySQL (XAMPP) |
| Platform Mobile | Flutter (khusus Supir) |
| Versi dokumen | 1.0 |
| Tanggal | 26 November 2026 |
| Status | Acuan utama sebelum menyusun `design.md`, `DATABASE.md`, `API_CONTRACT.md`, `AGENTS.md`, `TASKS.md` dan melakukan vibe coding di OpenAI Codex |
| Bahasa antarmuka sistem | Bahasa Indonesia |

> **Cara membaca dokumen ini.** Setiap kebutuhan diberi kode unik (mis. `FR-AUTH-03`) agar dapat dirujuk oleh dokumen turunan dan checklist Codex. Kata **WAJIB** / **DILARANG** berarti aturan non-negotiable; kata **DAPAT** berarti opsional. Prioritas: **P0** = wajib ada pada rilis pertama, **P1** = penting, **P2** = peningkatan.

---

# BAB 1 — RINGKASAN PRODUK, LATAR BELAKANG & INDIKATOR KEBERHASILAN

## 1.1 Ringkasan Produk

Sistem Operasional PJL adalah platform terintegrasi untuk perusahaan logistik kontainer **CV Putra Jaya Logistik**. Sistem terdiri dari:

1. **Aplikasi Web** untuk tiga peran kantor/bengkel: Super Admin, Admin Operasional, dan Mekanik.
2. **Aplikasi Mobile (Flutter)** untuk Supir, yang menerima tugas Delivery Order (DO), menginput data kontainer secara manual, menjalankan pelacakan GPS otomatis, dan mengunggah bukti foto lapangan.

Sistem mengelola siklus kerja dari pembuatan DO, penugasan supir dan unit truk, pengiriman kontainer (termasuk alur ekspor/pelabuhan), pelacakan lokasi, verifikasi bukti foto, penagihan, hingga perawatan armada di bengkel.

## 1.2 Latar Belakang & Masalah yang Diselesaikan

| No | Kondisi saat ini (manual/terpisah) | Dampak | Solusi dalam sistem |
|---|---|---|---|
| 1 | Pencatatan DO di buku/spreadsheet terpisah | Data ganda, salah catat, sulit dilacak | DO terpusat dengan penomoran otomatis `DO-YYYY-NNNN` |
| 2 | Posisi supir diketahui lewat telepon/pesan | Tidak ada visibilitas real-time | **Auto-GPS Live** dan peta Live GPS |
| 3 | Bukti pengiriman berupa foto di chat pribadi | Foto hilang, tidak ada verifikasi, sulit ditagih | **3 foto bukti wajib** per DO dan verifikasi Admin |
| 4 | Data NPE, segel, ukuran kontainer ditulis tangan | Salah dokumen, tertahan di pelabuhan | Kolom NPE, segel, ukuran pada DO + **Surat Jalan PDF** |
| 5 | Status truk di bengkel tidak diketahui bagian operasional | Truk rusak ditugaskan ke DO | **Auto-Lock Unit Bengkel** |
| 6 | Invoice disusun manual dari catatan DO | Penagihan terlambat/tidak akurat | Invoice dibuat dari DO `selesai` |
| 7 | Akun/akses tidak terkontrol | Risiko penyalahgunaan data | **RBAC 4 role** dan **ACC Super Admin** |

## 1.3 Tujuan Sistem

| Kode | Tujuan | Terkait modul |
|---|---|---|
| G-01 | Menggantikan pencatatan terpisah/manual menjadi satu sistem terintegrasi | Seluruh modul |
| G-02 | Menyediakan visibilitas posisi armada secara hampir real-time | Live GPS |
| G-03 | Menjamin kelengkapan bukti lapangan (3 foto) sebelum DO dinyatakan selesai | DO, Foto |
| G-04 | Mencegah penugasan unit yang sedang diservis | Maintenance, DO |
| G-05 | Mempercepat penerbitan Surat Jalan dan Invoice | DO, Invoice |
| G-06 | Mengendalikan akses pengguna lewat persetujuan tunggal Super Admin | Autentikasi |
| G-07 | Mendukung alur ekspor/pelabuhan (NPE, segel, ukuran kontainer) | DO |

## 1.4 Ruang Lingkup

### Termasuk (In Scope)
- Autentikasi, registrasi, dan persetujuan akun (Web dan Mobile).
- Master Supir, Master Unit, Master Customer.
- Delivery Order beserta cetak Surat Jalan PDF.
- Live GPS (peta Web) dan verifikasi 3 foto bukti.
- Maintenance/bengkel: transaksi servis, kunci unit, riwayat servis dan sparepart.
- Invoice dan cetak Invoice PDF.
- Notifikasi dalam aplikasi untuk supir.
- Dashboard per role.

### Tidak Termasuk (Out of Scope, versi 1.0)
- **Fitur Scan QR Code/barcode dalam bentuk apa pun (DILARANG).**
- Pembayaran online / integrasi payment gateway.
- Integrasi perangkat GPS hardware pihak ketiga (lokasi berasal dari ponsel supir).
- Integrasi akuntansi/ERP eksternal.
- Aplikasi iOS rilis publik (fokus Android; kode Flutter tetap lintas platform).
- Aplikasi mobile untuk Admin, Mekanik, atau Super Admin.
- Optimasi rute otomatis dan perhitungan ETA berbasis lalu lintas.
- Penggajian/uang jalan supir.

## 1.5 Asumsi & Batasan

| Kode | Asumsi/Batasan |
|---|---|
| A-01 | Web dijalankan di XAMPP (Apache + MySQL) pada server/PC kantor; akses dari jaringan kantor/LAN atau melalui hosting kelak. |
| A-02 | Supir memiliki ponsel Android dengan GPS, kamera, dan koneksi data. |
| A-03 | Logo resmi PJL disediakan pemilik pada `public/images/logo-pjl.png` (Web) dan `assets/images/logo_pjl.png` (Flutter). |
| A-04 | Satu DO mengangkut **satu kontainer**; satu DO ditugaskan ke **satu supir dan satu unit**. |
| A-05 | Satu supir hanya dapat memiliki **satu DO berstatus `dalam_perjalanan`** pada satu waktu. |
| A-06 | Runtime dan penyimpanan timestamp memakai `UTC`; zona bisnis/tampilan `Asia/Jakarta (WIB)`; mata uang Rupiah (IDR). |
| A-07 | Super Admin pertama dibuat melalui seeder (tidak melalui registrasi publik). |

## 1.6 Indikator Keberhasilan (KPI Produk)

| Kode | Indikator | Target setelah 3 bulan operasional |
|---|---|---|
| KPI-01 | Persentase DO selesai dengan 3 foto lengkap | 100% (dijamin sistem) |
| KPI-02 | Persentase DO yang dibuat melalui sistem (bukan manual) | ≥ 95% |
| KPI-03 | Waktu rata-rata pembuatan DO + cetak Surat Jalan | ≤ 3 menit |
| KPI-04 | Waktu rata-rata penerbitan invoice setelah DO selesai | ≤ 1 hari kerja |
| KPI-05 | Insiden unit servis tertugaskan pada DO | 0 kejadian |
| KPI-06 | Ketersediaan data lokasi saat DO `dalam_perjalanan` | ≥ 95% interval terkirim |
| KPI-07 | Akun aktif tanpa persetujuan Super Admin | 0 akun |
| KPI-08 | Waktu persetujuan akun baru oleh Super Admin | ≤ 1 hari kerja |
| KPI-09 | Adopsi supir (supir aktif memakai aplikasi) | ≥ 90% |
| KPI-10 | Error input nomor kontainer (format salah ditolak sistem) | Kesalahan format lolos = 0 |

---

# BAB 2 — PERAN PENGGUNA, MATRIKS HAK AKSES (RBAC) & BATASAN LARANGAN

## 2.1 Definisi Peran

| Role (`users.role`) | Nama | Platform | Tujuan peran |
|---|---|---|---|
| `super_admin` | Super Admin | Web | Akses penuh seluruh modul dan **otoritas tunggal** menyetujui/menolak akun baru |
| `admin` | Admin Operasional | Web | Mengelola operasional dan keuangan: DO, Live GPS, verifikasi foto, master data, invoice |
| `mekanik` | Mekanik | Web | Mengelola bengkel dan perawatan armada |
| `supir` | Supir | Mobile (Flutter) | Menjalankan DO di lapangan |

Status akun (`users.status`): `pending` (default), `active`, `rejected`.

## 2.2 Persona Singkat

| Persona | Kebutuhan utama | Frustrasi saat ini |
|---|---|---|
| **Super Admin (Pemilik/Manajer)** | Kontrol penuh, memantau seluruh operasi dan bengkel, mengendalikan siapa yang boleh masuk | Tidak tahu siapa mengakses data |
| **Admin Operasional (Staf Dispatch & Keuangan)** | Membuat DO cepat, tahu posisi supir, memverifikasi bukti, menerbitkan invoice | Telepon berulang ke supir, bukti tercecer |
| **Mekanik (Kepala Bengkel)** | Mencatat servis, mengunci unit, melacak sparepart | Unit yang sedang diperbaiki tetap ditugaskan |
| **Supir** | Aplikasi sederhana: lihat tugas, isi nomor kontainer, ambil foto, jalan | Banyak pelaporan manual via chat |

## 2.3 Matriks Hak Akses Menu Web

Legenda: **C**=Create, **R**=Read, **U**=Update, **D**=Delete, **A**=Approve/Reject, **V**=Verify, **P**=Print/Cetak, `—`=tidak ada akses (**menu tidak ditampilkan dan route menolak dengan HTTP 403**).

| Modul / Menu | Super Admin | Admin Operasional | Mekanik |
|---|---|---|---|
| Dashboard (operasional) | R | R | — |
| Persetujuan Akun | **R, A** | **—** | — |
| Manajemen Pengguna (aktif/nonaktif, buat akun) | C R U D | — | — |
| Delivery Order (DO) | C R U D P | C R U D P | — |
| Live GPS & Verifikasi 3 Foto | R V | R V | — |
| Master Supir (termasuk foto profil) | C R U D | C R U D | — |
| Master Unit | C R U D | C R U (tidak dapat mengubah status `terkunci_servis`) | R (daftar unit hanya melalui Status Armada) |
| Master Customer | C R U D | C R U D | **—** |
| Invoice | C R U D P | C R U D P | **—** |
| Ringkasan Bengkel | R | **—** | R |
| Transaksi Maintenance | C R U D | **— (DILARANG)** | C R U D |
| Status Armada & Kunci Unit | R U | — | R U |
| Riwayat Servis & Sparepart | R | — | C R U D |
| Pengaturan Profil Sendiri | R U | R U | R U |

## 2.4 Matriks Hak Akses Mobile (Supir)

| Fitur | Supir |
|---|---|
| Registrasi akun dan membuat password (status `pending`) | C |
| Login (hanya setelah `active`) | ✔ |
| Melihat DO yang ditugaskan kepadanya | R |
| Menginput nomor kontainer manual, nomor segel saat Mulai Perjalanan | U |
| Memulai perjalanan (mengaktifkan Auto-GPS) | U |
| Mengunggah 3 foto bukti | C |
| Check-in CP2–CP6 dan menyelesaikan DO hanya pada CP6 | U |
| Melihat riwayat DO miliknya dan status verifikasi foto | R |
| Melihat status unit yang ditugaskan dan riwayat servis singkat | R |
| Melihat notifikasi | R |
| Melihat profil dan foto profil | R (**foto tidak dapat diubah supir**) |
| Melihat tarif DO, invoice, data customer lengkap, atau data supir lain | **— (DILARANG)** |

## 2.5 Batasan Larangan (Ringkasan)

| Kode | Larangan | Penegakan |
|---|---|---|
| L-01 | **Admin Operasional DILARANG** melihat menu `Persetujuan Akun` | Menu tidak dirender + route 403 |
| L-02 | **Admin Operasional DILARANG** membuat/mengubah/menghapus `Maintenance` | Route 403 |
| L-03 | **Mekanik DILARANG** melihat data Delivery Order, Customer, dan Invoice | Menu tidak dirender + route 403 + query tidak memuat relasi DO/Customer |
| L-04 | Hanya **Super Admin** yang boleh mengubah status akun menjadi `active`/`rejected` | Policy + route 403 |
| L-05 | **DILARANG** fitur Scan QR/barcode di Web maupun Mobile | Tidak ada ikon, tombol, paket, kolom |
| L-06 | **DILARANG** toggle/switch role pada sidebar Web | Sidebar hanya menampilkan menu sesuai role login |
| L-07 | Supir **DILARANG** mengubah foto profil sendiri | Tidak ada UI/endpoint |
| L-08 | Akun `pending`/`rejected` **DILARANG** memperoleh sesi/token | Middleware login + API 403 |
| L-09 | Unit `terkunci_servis` **DILARANG** dapat dipilih pada DO | Filter dropdown + validasi server |
| L-10 | CP5/DO **DILARANG** dilanjutkan tanpa 3 bukti customer; DO **DILARANG** selesai sebelum CP6 | Validasi server + tombol disabled |
| L-11 | Supir **DILARANG** mengakses DO milik supir lain | Policy kepemilikan |

## 2.6 Penegakan Berlapis

Setiap pembatasan wajib diterapkan di **empat lapis**: (1) menu/UI tidak dirender, (2) route middleware role, (3) policy/kepemilikan data pada controller, dan (4) pengujian otomatis yang membuktikan respons 403.

---

# BAB 3 — KEBUTUHAN FUNGSIONAL PER MODUL

## 3.1 Modul Autentikasi & Persetujuan Super Admin (ACC)

### 3.1.1 Tujuan
Memastikan setiap pengguna baru melewati persetujuan Super Admin sebelum dapat mengakses sistem.

### 3.1.2 Kebutuhan Fungsional

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-AUTH-01 | Pengguna calon `admin`, `mekanik` dapat mendaftar lewat halaman **Daftar Akun** di Web (memilih jenis akun, mengisi nama, email, no. HP, dan **membuat password** dengan konfirmasi). Pengguna calon `supir` mendaftar lewat aplikasi mobile atau dibuatkan oleh Admin. | P0 |
| FR-AUTH-02 | Seluruh akun baru yang membuat password **langsung berstatus `pending`**, password disimpan ter-hash, role tidak dapat dipilih menjadi `super_admin` melalui pendaftaran. | P0 |
| FR-AUTH-03 | Saat akun `pending` mencoba login, sistem **menolak akses**, tidak membuat sesi/token, dan menampilkan modal/notifikasi **"Menunggu Persetujuan Super Admin"** (Web: modal pada halaman login; Mobile: modal; API: HTTP 403 `{"status":"pending_approval","message":"Menunggu Persetujuan Super Admin"}`). | P0 |
| FR-AUTH-04 | Akun `rejected` yang mencoba login mendapat pesan "Pendaftaran Anda ditolak. Hubungi Super Admin." dan akses ditolak. | P0 |
| FR-AUTH-05 | Halaman **Persetujuan Akun** (hanya Super Admin) menampilkan daftar akun `pending` (nama, email, no. HP, role diajukan, tanggal daftar) dengan tab Menunggu, Disetujui, Ditolak. | P0 |
| FR-AUTH-06 | Super Admin menekan **Setujui** → status `active`, `approved_by` dan `approved_at` terisi; atau **Tolak** → status `rejected` (alasan opsional). | P0 |
| FR-AUTH-07 | Hanya `super_admin` yang dapat melakukan FR-AUTH-06. Role lain mendapat 403. | P0 |
| FR-AUTH-08 | Setelah disetujui, pengguna dapat login pada percobaan berikutnya tanpa mendaftar ulang. Notifikasi persetujuan dikirim (notifikasi dalam aplikasi untuk supir; email opsional). | P1 |
| FR-AUTH-09 | Login Web berdasarkan email + password; redirect per role: `super_admin`/`admin` → Dashboard, `mekanik` → Ringkasan Bengkel. | P0 |
| FR-AUTH-10 | Pembatasan percobaan login (maks 5 percobaan/menit per kombinasi IP dan email). | P0 |
| FR-AUTH-11 | Logout menghapus sesi (Web) atau token (Mobile). | P0 |
| FR-AUTH-12 | Reset password untuk supir melalui email + kode berlaku 15 menit. Untuk akun Web, Super Admin dapat mengatur ulang password pengguna. | P1 |
| FR-AUTH-13 | Super Admin dapat menonaktifkan akun aktif (kembali ke `rejected`/nonaktif) sehingga sesi/token langsung tidak valid. | P1 |
| FR-AUTH-14 | Akun Super Admin awal dibuat melalui seeder. Super Admin wajib mengganti password awal saat login pertama. | P0 |
| FR-AUTH-15 | Mobile tidak menyediakan login sosial (Google/Facebook). | P0 |

### 3.1.3 Kriteria Penerimaan (Acceptance Criteria)

- **AC-AUTH-1:** Diberikan akun `pending`, ketika login dengan kredensial benar, maka sistem tidak membuat sesi/token dan menampilkan "Menunggu Persetujuan Super Admin".
- **AC-AUTH-2:** Diberikan Admin Operasional login, ketika mengakses URL `/persetujuan-akun`, maka respons HTTP 403.
- **AC-AUTH-3:** Diberikan Super Admin menyetujui akun, maka kolom `status = active`, `approved_by` = id Super Admin, `approved_at` terisi, dan login berhasil pada percobaan berikutnya.
- **AC-AUTH-4:** Pendaftaran dengan email yang sudah terdaftar ditolak dengan pesan validasi.

---

## 3.2 Modul Master Data & Sinkronisasi Foto Profil Supir

### 3.2.1 Master Supir

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MSP-01 | Admin Operasional dan Super Admin dapat menambah, melihat, mengubah, dan menghapus data supir: nama, email, no. HP, nomor SIM, masa berlaku SIM, alamat, `status_tugas` (`standby`, `bertugas`, `nonaktif`). | P0 |
| FR-MSP-02 | Saat membuat supir dari Master Supir, akun user dengan role `supir` dibuat; akun yang dibuat Admin tetap mengikuti aturan persetujuan (status `pending` sampai di-ACC Super Admin) kecuali Super Admin sendiri yang membuatnya (langsung `active`). | P0 |
| FR-MSP-03 | **Foto profil supir diunggah oleh Admin Operasional/Super Admin** di form Master Supir (JPG/PNG, maks 2 MB, dipotong persegi). | P0 |
| FR-MSP-04 | **Sinkronisasi:** foto yang diunggah otomatis tampil pada **halaman Profil** dan **Beranda** aplikasi mobile supir melalui URL absolut pada `GET /api/driver/profile`, tanpa tindakan supir. | P0 |
| FR-MSP-05 | Bila foto belum ada, mobile menampilkan avatar inisial berlatar biru. | P0 |
| FR-MSP-06 | Aplikasi mobile **tidak** menyediakan fitur ubah foto profil. | P0 |
| FR-MSP-07 | Pengingat: supir dengan masa berlaku SIM < 30 hari ditandai badge kuning di Master Supir dan notifikasi `sim_expiring` ke supir. | P2 |
| FR-MSP-08 | Supir dengan DO aktif tidak dapat dihapus (hanya dinonaktifkan). | P0 |
| FR-MSP-09 | Pencarian, filter status tugas, dan paginasi. | P0 |

### 3.2.2 Master Unit (Truk)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MUN-01 | Admin/Super Admin mengelola unit: kode unit, nomor polisi (unik), merk, jenis kendaraan, tahun. | P0 |
| FR-MUN-02 | Status unit: `tersedia`, `dalam_perjalanan`, `terkunci_servis`. Status diubah **otomatis** oleh sistem (DO dan Maintenance). | P0 |
| FR-MUN-03 | Admin **tidak dapat** mengubah manual status `terkunci_servis` (hanya Mekanik/Super Admin lewat penyelesaian servis). | P0 |
| FR-MUN-04 | Unit dengan relasi DO/servis tidak dapat dihapus (RESTRICT). | P0 |
| FR-MUN-05 | Badge status berwarna: hijau (`tersedia`), biru (`dalam_perjalanan`), merah (`terkunci_servis`). | P0 |

### 3.2.3 Master Customer

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MCU-01 | Admin/Super Admin mengelola customer: nama perusahaan, nama PIC, no. telepon, email, alamat penagihan, NPWP. | P0 |
| FR-MCU-02 | Customer yang sudah memiliki DO/invoice tidak dapat dihapus. | P0 |
| FR-MCU-03 | **Mekanik tidak memiliki akses** ke Master Customer. | P0 |

---

## 3.3 Modul Delivery Order (DO) & Cetak Surat Jalan PDF

### 3.3.1 Pembuatan & Pengelolaan DO

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-DO-01 | Admin/Super Admin membuat DO dengan: Customer, Supir, Unit, **Ukuran Kontainer (`20ft`/`40ft`)**, **Nomor Segel** (opsional), **Nomor NPE** (opsional, untuk ekspor/pelabuhan), Catatan Muatan, Lokasi Depo Asal, Lokasi Tujuan, Tanggal Muat, Tarif Pengiriman. | P0 |
| FR-DO-02 | Nomor DO dibuat otomatis berformat `DO-YYYY-NNNN` dan unik. | P0 |
| FR-DO-03 | **Nomor kontainer berupa kolom teks manual** (contoh `CONT001234`, `TCNU8717061`). Admin dapat mengisinya saat membuat DO bila sudah diketahui; **wajib terisi** paling lambat saat supir menekan Mulai Perjalanan. Format: 4 huruf + 6–7 angka (`^[A-Z]{4}\d{6,7}$`), otomatis huruf kapital. | P0 |
| FR-DO-04 | **Dropdown Unit hanya menampilkan unit `tersedia`.** Unit `terkunci_servis` dan `dalam_perjalanan` tidak muncul; validasi server menolak bila dipaksa. | P0 |
| FR-DO-05 | Dropdown Supir hanya menampilkan supir `active`, bukan `nonaktif`, dan tidak sedang `bertugas`. | P0 |
| FR-DO-06 | Status DO: `siap_berangkat` → `dalam_perjalanan` → `selesai`; cabang `dibatalkan`. | P0 |
| FR-DO-07 | DO hanya dapat diubah/dibatalkan saat `siap_berangkat`. DO `selesai` dikunci (kecuali koreksi oleh Super Admin dengan jejak audit). | P0 |
| FR-DO-08 | Daftar DO dengan filter status, tanggal, customer, supir, serta pencarian nomor DO/kontainer. | P0 |
| FR-DO-09 | Supir menerima notifikasi `do_assigned` saat DO dibuat/ditugaskan. | P0 |
| FR-DO-10 | Mekanik **tidak dapat** melihat DO. | P0 |
| FR-DO-11 | Saat supir menekan Mulai Perjalanan: `status = dalam_perjalanan`, `waktu_mulai_gps` tercatat, unit `dalam_perjalanan`, supir `bertugas`. | P0 |
| FR-DO-12 | CP1–CP6 dicatat berurutan; unit tetap `dalam_perjalanan` sampai CP6 di depo pengembalian. CP6 mengubah DO menjadi `selesai`, mencatat `waktu_selesai`, melepas unit ke `tersedia`, dan mengembalikan supir ke `standby`. | P0 |
| FR-DO-13 | Pembatalan DO mewajibkan alasan; unit/supir dibebaskan. | P1 |
| FR-DO-14 | **Tidak ada fitur Scan QR** pada DO maupun input kontainer. | P0 |

### 3.3.2 Cetak Surat Jalan (PDF)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-SJ-01 | Admin/Super Admin dapat mencetak **Surat Jalan** dari detail DO (unduh PDF `SuratJalan_{nomor_do}.pdf`, A4 portrait). | P0 |
| FR-SJ-02 | Kop dokumen memuat **logo resmi CV Putra Jaya Logistik**, nama perusahaan, alamat, dan telepon. | P0 |
| FR-SJ-03 | Isi wajib: **Nomor DO**, **Tanggal Kirim**, **Tujuan Customer** (nama perusahaan + lokasi tujuan), **Nomor Kontainer**, **Ukuran** (`20ft`/`40ft`), **Nomor Segel**, **Nomor NPE**, **Nopol Unit**, **Nama Supir**, Depo Asal, **Depo Pengembalian Kontainer**, dan Catatan Muatan. Jika `depo_kembali` kosong, tampilkan depo asal; bidang kosong lain ditampilkan "-". | P0 |
| FR-SJ-04 | Terdapat **tiga kolom tanda tangan**: **Hormat Kami/Admin**, **Supir**, **Penerima**. | P0 |
| FR-SJ-05 | Surat Jalan **tidak memuat QR Code/barcode** dan **tidak memuat tarif**. | P0 |
| FR-SJ-06 | Surat Jalan dapat dicetak ulang kapan saja selama DO bukan `dibatalkan`; bila nomor kontainer belum terisi, tampil peringatan "Nomor kontainer belum diisi" (cetak tetap diizinkan sebagai draf). | P1 |
| FR-SJ-07 | Pencetakan dicatat (siapa, kapan) pada log aktivitas. | P2 |

### 3.3.3 Alur Supir pada DO (Mobile)

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-DOM-01 | Supir melihat daftar penugasan (`siap_berangkat`, `dalam_perjalanan`) dan riwayat (`selesai`). | P0 |
| FR-DOM-02 | Detail DO menampilkan customer, rute, tanggal muat, ukuran kontainer, segel, NPE (bila ada), catatan muatan. **Tarif tidak ditampilkan.** | P0 |
| FR-DOM-03 | Sebelum Mulai Perjalanan, supir mengisi **Nomor Kontainer secara manual** (dan nomor segel bila belum ada). Validasi format dilakukan di aplikasi dan server. | P0 |
| FR-DOM-04 | Tombol `Mulai Perjalanan` meminta izin lokasi; bila ditolak, perjalanan tidak dapat dimulai. | P0 |
| FR-DOM-05 | Supir tidak dapat memulai DO bila unit `terkunci_servis` (pesan "Unit sedang dalam servis bengkel") atau bila sudah memiliki DO `dalam_perjalanan` lain. | P0 |
| FR-DOM-06 | Detail DO menampilkan stepper enam checkpoint. CP1 otomatis saat mulai; supir mencatat CP2–CP6 dengan GPS; CP6 hanya dapat diselesaikan setelah kontainer kosong diserahkan di depo pengembalian. | P0 |
| FR-DOM-07 | Detail DO dan Surat Jalan menampilkan `depo_kembali`; nilai kosong berarti depo pengambilan. | P0 |

### 3.3.4 Kriteria Penerimaan

- **AC-DO-1:** Diberikan unit `terkunci_servis`, ketika Admin membuka form DO, maka unit tidak muncul pada dropdown; ketika Admin mengirim `unit_id` unit tersebut lewat request manual, maka server menolak (422).
- **AC-DO-2:** Diberikan DO `siap_berangkat`, ketika supir mengirim nomor kontainer `ABC123`, maka ditolak dengan pesan format tidak valid; `TCNU8717061` diterima.
- **AC-DO-3:** Diberikan DO, ketika Admin menekan Cetak Surat Jalan, maka PDF memuat logo PJL, seluruh field FR-SJ-03, dan tiga kolom tanda tangan FR-SJ-04.
- **AC-DO-4:** Tidak ada elemen UI/kode untuk scan QR pada Web maupun Mobile.

---

## 3.4 Modul Live GPS & Verifikasi 3 Foto

### 3.4.1 Auto-GPS Live

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-GPS-01 | Pelacakan GPS **dimulai otomatis** saat supir menekan `Mulai Perjalanan`; **tidak ada tombol kirim lokasi manual**. | P0 |
| FR-GPS-02 | Aplikasi mengirim koordinat (lat, lng, kecepatan, waktu) setiap 10–15 detik selama DO `dalam_perjalanan`, termasuk saat aplikasi di latar belakang (foreground service dengan notifikasi pengguna). | P0 |
| FR-GPS-03 | Bila koneksi terputus, titik lokasi disimpan lokal dan dikirim ulang (batch) saat online. | P0 |
| FR-GPS-04 | Pelacakan berhenti otomatis saat DO `selesai`/`dibatalkan` atau server menolak karena DO tidak aktif. | P0 |
| FR-GPS-05 | Web **Live GPS**: peta dengan marker truk untuk setiap DO `dalam_perjalanan`, diperbarui berkala (10–15 detik), menampilkan nama supir, nopol, nomor DO, kecepatan, dan waktu pembaruan terakhir. | P0 |
| FR-GPS-06 | Klik DO menampilkan jejak rute (polyline dari log) dan panel detail. | P1 |
| FR-GPS-07 | Penanda "Tidak ada sinyal" bila pembaruan terakhir > 2 menit. | P1 |
| FR-GPS-08 | Log lokasi disimpan minimal 90 hari; setelah itu dapat diarsipkan. | P2 |
| FR-GPS-09 | Hanya Super Admin dan Admin yang dapat melihat Live GPS. Mekanik tidak. | P0 |

### 3.4.2 Bukti 3 Foto Wajib

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-FOTO-01 | Setiap DO mewajibkan 3 bukti customer: `foto_kontainer`, `foto_segel`, dan `surat_jalan_ttd` (Surat Jalan bertanda tangan penerima), diunggah setelah CP4 dan sebelum CP5. | P0 |
| FR-FOTO-02 | Foto diambil dengan kamera biasa (bukan scan); sistem mencatat koordinat dan waktu pengambilan. | P0 |
| FR-FOTO-03 | Unggah bukti hanya dapat dilakukan pada DO `dalam_perjalanan` setelah CP4 dan sebelum CP5. Satu foto per jenis bukti; unggah ulang menggantikan foto selama belum terverifikasi. | P0 |
| FR-FOTO-04 | CP5 **nonaktif sampai ketiga bukti customer tersimpan**; status DO dan unit tetap berjalan pada CP4/CP5. Hanya check-in CP6 di depo pengembalian yang menyelesaikan DO dan melepaskan unit. | P0 |
| FR-FOTO-05 | Format JPG/PNG, maks 5 MB (dikompres server maks 1600 px sisi terpanjang). | P0 |
| FR-FOTO-06 | Bila unggah gagal karena koneksi, foto diantrekan lokal dan diunggah ulang otomatis. | P1 |

### 3.4.3 Verifikasi Foto oleh Admin

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-VER-01 | Admin/Super Admin melihat timeline 3 foto per DO (gambar, tahap, waktu, koordinat) pada halaman Live GPS & Bukti Foto. | P0 |
| FR-VER-02 | Admin menekan `Verifikasi` per foto (mengisi `verified_by`, `verified_at`). Foto yang sudah terverifikasi tidak dapat diganti supir. | P0 |
| FR-VER-03 | Admin dapat menolak foto dengan alasan (mis. buram); supir diberi notifikasi dan dapat mengunggah ulang foto tahap tersebut (membuka kembali status foto). | P1 |
| FR-VER-04 | DO dianggap **Terverifikasi Penuh** bila ketiga foto terverifikasi; status ini tampil di riwayat Web dan Mobile ("Terverifikasi oleh {Admin}"). | P0 |
| FR-VER-05 | Invoice hanya dapat diterbitkan untuk DO `selesai`; penerbitan untuk DO yang belum Terverifikasi Penuh menampilkan peringatan (P1: dapat dijadikan syarat wajib sesuai kebijakan perusahaan). | P1 |

### 3.4.4 Kriteria Penerimaan

- **AC-GPS-1:** Setelah Mulai Perjalanan, minimal satu titik lokasi masuk ke `gps_logs` dalam 30 detik tanpa tindakan supir tambahan.
- **AC-FOTO-1:** Check-in CP5 ditolak 422 bila salah satu bukti customer belum ada; `complete` ditolak 409 sebelum CP6; setelah CP6 DO selesai dan unit tersedia.
- **AC-CP-1:** CP1 otomatis tercatat saat start; permintaan checkpoint di luar urutan ditolak 409.
- **AC-CP-2:** Unit tetap `dalam_perjalanan` setelah CP4 dan CP5, lalu menjadi `tersedia` pada CP6.
- **AC-FOTO-2:** Diberikan foto yang sudah diverifikasi, ketika supir mengunggah ulang, maka ditolak 409.
- **AC-VER-1:** Setelah Admin memverifikasi ketiga foto, DO tampil "Terverifikasi" pada Riwayat mobile dan Web.

---

## 3.5 Modul Maintenance, Bengkel & Auto-Lock Unit

### 3.5.1 Transaksi Maintenance

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MNT-01 | **Mekanik** dan Super Admin membuat transaksi servis: Unit, Tanggal Masuk, Keluhan/Kerusakan, dan rincian item. Admin Operasional **tidak** dapat membuat/mengubah/menghapus. | P0 |
| FR-MNT-02 | Kode servis otomatis `SRV-YYYY-NNNN`. | P0 |
| FR-MNT-03 | Rincian item berkategori `sparepart` atau `jasa`: nama item, qty, harga satuan, subtotal otomatis; **total biaya** dihitung otomatis. | P0 |
| FR-MNT-04 | Status servis: `sedang_servis` → `selesai`. Penyelesaian mengisi `tanggal_selesai`. | P0 |
| FR-MNT-05 | Servis tidak dapat dibuat untuk unit yang `dalam_perjalanan` (pesan "Unit sedang digunakan pada DO aktif"). | P0 |
| FR-MNT-06 | Hanya satu servis `sedang_servis` per unit pada satu waktu. | P0 |
| FR-MNT-07 | Servis `selesai` dikunci; koreksi hanya oleh Super Admin. | P1 |

### 3.5.2 Auto-Lock Unit Bengkel

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-LOCK-01 | **Saat transaksi servis aktif disimpan, status unit otomatis menjadi `terkunci_servis`.** | P0 |
| FR-LOCK-02 | Unit `terkunci_servis` **tidak muncul** pada dropdown unit form DO Admin dan ditolak validasi server. | P0 |
| FR-LOCK-03 | Unit kembali `tersedia` **hanya** ketika Mekanik/Super Admin menandai servis `selesai`. | P0 |
| FR-LOCK-04 | Bila DO berstatus `siap_berangkat` sudah terlanjur menggunakan unit yang kemudian dikunci, sistem menampilkan peringatan kepada Admin (daftar DO terdampak) agar mengganti unit; supir tidak dapat memulai DO tersebut (FR-DOM-05). | P0 |
| FR-LOCK-05 | Supir melihat banner "Unit sedang dalam servis bengkel" pada layar Status Armada. | P1 |
| FR-LOCK-06 | Penguncian dan pembukaan dijalankan dalam satu transaksi database (atomik). | P0 |

### 3.5.3 Panel Mekanik

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-MEK-01 | **Ringkasan Bengkel:** KPI (unit sedang servis, unit tersedia, servis selesai bulan ini, biaya servis bulan ini), donut status armada, daftar servis terbaru. | P0 |
| FR-MEK-02 | **Status Armada & Kunci Unit:** kartu unit (nopol, merk, status); unit terkunci memiliki ikon gembok dan tombol `Tandai Servis Selesai`. | P0 |
| FR-MEK-03 | **Riwayat Servis & Sparepart:** tabel riwayat dengan filter unit/tanggal/kategori, dan total biaya per unit. | P0 |
| FR-MEK-04 | Mekanik hanya melihat data unit dan servis; **tidak** melihat DO, customer, supir tujuan, atau invoice. | P0 |
| FR-MEK-05 | Super Admin dapat mengakses seluruh menu bengkel (grup "Maintenance & Bengkel"). | P0 |

### 3.5.4 Kriteria Penerimaan

- **AC-MNT-1:** Diberikan unit `tersedia`, ketika Mekanik menyimpan servis, maka `units.status = terkunci_servis` dan unit hilang dari dropdown DO.
- **AC-MNT-2:** Diberikan unit `terkunci_servis`, ketika Mekanik menandai servis `selesai`, maka `units.status = tersedia` dan unit muncul kembali pada dropdown DO.
- **AC-MNT-3:** Diberikan Admin Operasional, ketika mengakses route Maintenance, maka respons 403.
- **AC-MNT-4:** Diberikan Mekanik, ketika mengakses route DO/Customer/Invoice, maka respons 403.

---

## 3.6 Modul Invoice

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-INV-01 | Admin/Super Admin membuat invoice dari DO `selesai`; satu DO = satu invoice. | P0 |
| FR-INV-02 | Nomor invoice otomatis `INV-YYYY-NNNN`. | P0 |
| FR-INV-03 | Data invoice: DO, customer, tanggal terbit, jatuh tempo, total tagihan (default dari `tarif_pengiriman`, dapat disesuaikan sebelum terbit), status pembayaran. | P0 |
| FR-INV-04 | Status pembayaran: `belum_dibayar`, `lunas`. Jatuh tempo terlewati ditandai merah (indikator tampilan, bukan status database terpisah). | P0 |
| FR-INV-05 | Cetak **Invoice PDF** berkop logo resmi PJL: data customer, rincian DO (nomor DO, rute, kontainer), total, jatuh tempo, informasi pembayaran. Tanpa QR Code. | P0 |
| FR-INV-06 | Daftar invoice dengan filter status, customer, periode; ringkasan total belum dibayar. | P0 |
| FR-INV-07 | Invoice `lunas` dikunci; pembatalan oleh Super Admin dengan alasan. | P1 |
| FR-INV-08 | **Mekanik dan Supir tidak memiliki akses invoice.** | P0 |

---

## 3.7 Dashboard & Notifikasi

| ID | Kebutuhan | Prioritas |
|---|---|---|
| FR-DSH-01 | Dashboard Super Admin/Admin: 4 KPI (Total DO Hari Ini, DO Dalam Perjalanan, Siap Berangkat, Tingkat Selesai), banner sorotan, donut status DO, DO terbaru, top supir. | P0 |
| FR-DSH-02 | Super Admin juga melihat jumlah akun `pending` dan pintasan ke Persetujuan Akun. | P0 |
| FR-DSH-03 | Mekanik melihat Ringkasan Bengkel sebagai beranda. | P0 |
| FR-NTF-01 | Notifikasi dalam aplikasi supir: `do_assigned`, `account_approved`, `photo_verified`, `photo_rejected`, `sim_expiring`, `unit_locked`. | P1 |
| FR-NTF-02 | Notifikasi Web (lonceng) untuk Super Admin: akun baru `pending`; untuk Admin: foto bukti baru terunggah, DO selesai. | P1 |

---

## 3.8 Ringkasan Layar Mobile Supir

Aplikasi mobile terdiri dari 15 layar (detail visual pada `design.md`):

| No | Layar | Fungsi inti |
|---|---|---|
| 1 | Splash | Logo PJL, cek sesi |
| 2 | Welcome | Pintu masuk Masuk/Daftar |
| 3 | Login | Login + modal "Menunggu Persetujuan Super Admin" |
| 4 | Daftar Akun & Buat Password | Registrasi status `pending` |
| 5 | Reset Password | Kode reset + password baru |
| 6 | Beranda Supir | Foto profil sinkron, DO aktif, ringkasan |
| 7 | Daftar Penugasan DO | Daftar DO |
| 8 | Detail DO | Input nomor kontainer manual, Mulai Perjalanan |
| 9 | Bukti Customer & Checkpoint | Tiga bukti setelah CP4, lalu CP5 dan CP6 |
| 10 | Live GPS Tracking | Peta, Auto-GPS aktif |
| 11 | Riwayat Pengiriman | DO selesai |
| 12 | Detail Riwayat Terverifikasi | Timeline foto + status verifikasi |
| 13 | Notifikasi | Daftar notifikasi |
| 14 | Profil Supir | Data supir, foto read-only |
| 15 | Status Armada | Status unit dan servis |

---

# BAB 4 — ALUR PROSES BISNIS END-TO-END

## 4.1 Alur Normal (Happy Path)

```
[1] Pendaftaran      Supir/Admin/Mekanik daftar & buat password → status pending
[2] ACC              Super Admin menyetujui → status active
[3] Master Data      Admin melengkapi Master Supir (+ upload foto profil), Unit, Customer
[4] Buat DO          Admin membuat DO (customer, supir, unit tersedia, ukuran, segel, NPE, tarif)
[5] Surat Jalan      Admin mencetak Surat Jalan PDF ber-kop PJL (3 kolom tanda tangan)
[6] Notifikasi       Supir menerima notifikasi DO baru di aplikasi
[7] Input Kontainer  Supir mengisi nomor kontainer manual (mis. TCNU8717061) + segel
[8] Mulai            Supir menekan Mulai Perjalanan → izin lokasi → Auto-GPS aktif,
                     CP1 tercatat, DO dan unit dalam_perjalanan, supir bertugas
[9] Ke Depo          Supir check-in CP2 tiba depo pengambilan, lalu CP3 keluar depo
[10] Customer        Supir check-in CP4, bongkar kontainer, unggah foto kontainer,
                     foto segel, dan Surat Jalan bertanda tangan penerima
[11] Pantau          Admin memantau rute pergi/balik dan CP1–CP6 pada peta Web
[12] Kembali          Supir menuju depo pengembalian dan check-in CP5
[13] Selesai         Supir menyerahkan kontainer kosong, check-in CP6; DO selesai,
                     unit tersedia, supir standby, Auto-GPS berhenti
[14] Verifikasi      Admin memverifikasi 3 bukti customer → DO Terverifikasi Penuh
[15] Invoice         Admin menerbitkan Invoice (dan cetak PDF) → status belum_dibayar
[16] Pelunasan       Admin menandai invoice lunas
```

## 4.2 Diagram Status

**Akun**
```
(daftar) → pending ──Setujui(Super Admin)──► active
                  └─Tolak(Super Admin)────► rejected
active ──Nonaktifkan(Super Admin)──► rejected
```

**DO**
```
siap_berangkat ──Mulai / CP1──► dalam_perjalanan ──CP2──CP3──CP4──CP5──CP6──► selesai
      └──Batalkan (Admin, + alasan)──► dibatalkan
```

**Unit**
```
tersedia ──DO dimulai──► dalam_perjalanan ──CP4/CP5: tetap berjalan──CP6──► tersedia
tersedia ──Servis disimpan (Mekanik)──► terkunci_servis ──Servis selesai──► tersedia
```

**Servis**: `sedang_servis` → `selesai`.
**Foto**: belum ada → terunggah → terverifikasi (atau ditolak → unggah ulang).
**Invoice**: `belum_dibayar` → `lunas`.

## 4.3 Alur Bengkel dan Auto-Lock

```
Mekanik memilih unit (tersedia) → mengisi keluhan & item → Simpan
   → servis: sedang_servis ; unit: terkunci_servis (atomik)
   → Admin: unit hilang dari dropdown DO
   → (bila ada DO siap_berangkat memakai unit itu) → peringatan ke Admin
Mekanik menyelesaikan perbaikan → Tandai Servis Selesai
   → servis: selesai ; unit: tersedia → unit muncul kembali di dropdown DO
```

## 4.4 Skenario Tertahan / Error / Pengecualian

| ID | Kondisi | Perilaku sistem yang diharapkan |
|---|---|---|
| EX-01 | Akun `pending` mencoba login | Akses ditolak; modal "Menunggu Persetujuan Super Admin"; tanpa sesi/token |
| EX-02 | Akun `rejected` mencoba login | Ditolak; pesan "Pendaftaran Anda ditolak. Hubungi Super Admin." |
| EX-03 | Admin mengakses URL Persetujuan Akun/Maintenance langsung | HTTP 403 (meski URL diketik manual) |
| EX-04 | Mekanik mengakses DO/Customer/Invoice | HTTP 403 |
| EX-05 | Format nomor kontainer salah | Validasi menolak: "Format nomor kontainer tidak valid. Contoh: CONT001234" |
| EX-06 | Unit yang dipilih pada DO terlanjur dikunci servis | Server menolak (422); supir tidak bisa mulai; Admin diminta mengganti unit |
| EX-07 | Mekanik menyimpan servis untuk unit `dalam_perjalanan` | Ditolak: "Unit sedang digunakan pada DO aktif." |
| EX-08 | Supir menyelesaikan DO dengan foto < 3 | Tombol nonaktif; server 422 dengan daftar tahap kurang |
| EX-09 | Izin lokasi ditolak supir | Perjalanan tidak dapat dimulai; dialog arahan ke pengaturan |
| EX-10 | GPS/koneksi terputus saat perjalanan | Titik disimpan lokal & dikirim batch saat online; Web menampilkan "Tidak ada sinyal" bila > 2 menit |
| EX-11 | Unggah foto gagal (jaringan) | Antrean lokal & coba ulang otomatis; supir melihat status "Menunggu unggah" |
| EX-12 | Supir mengunggah ulang foto yang sudah terverifikasi | Ditolak 409 |
| EX-13 | Supir sudah memiliki DO `dalam_perjalanan` lain | Memulai DO baru ditolak 409 |
| EX-14 | Token kedaluwarsa/dicabut | 401 → aplikasi kembali ke Login |
| EX-15 | Super Admin menonaktifkan akun yang sedang login | Sesi/token tidak valid pada permintaan berikutnya |
| EX-16 | Admin membatalkan DO yang sudah `dalam_perjalanan` | Ditolak; hanya `siap_berangkat` yang dapat dibatalkan (koreksi khusus oleh Super Admin) |
| EX-17 | Invoice dibuat untuk DO belum `selesai` | Ditolak |
| EX-18 | Email pendaftaran sudah terdaftar | Validasi unik; pesan jelas |
| EX-19 | Nomor DO/invoice bentrok akibat dua permintaan serentak | Penomoran memakai transaksi/penguncian agar tetap unik |
| EX-20 | File logo PJL belum tersedia | Fallback visual "PJL"; sistem tidak error; PDF tetap tercetak tanpa logo dengan peringatan log |
| EX-21 | Supir salah menekan Mulai Perjalanan | Koreksi hanya oleh Admin/Super Admin (reset DO ke `siap_berangkat`) dengan jejak audit |
| EX-22 | Unggah file bukan gambar / melebihi ukuran | Ditolak 422 dengan pesan jelas |

---

# BAB 5 — KEBUTUHAN NON-FUNGSIONAL, KEAMANAN, STANDAR VISUAL & CATATAN MIGRASI

## 5.1 Kebutuhan Non-Fungsional

| ID | Kategori | Kebutuhan |
|---|---|---|
| NFR-01 | Performa | Halaman Web utama dimuat ≤ 3 detik pada jaringan LAN; respons API rata-rata ≤ 500 ms (tanpa unggah foto). |
| NFR-02 | Skalabilitas | Mendukung ≥ 50 supir aktif dan ≥ 100 DO/hari; `gps_logs` diindeks `(delivery_order_id, recorded_at)`. |
| NFR-03 | Ketersediaan | Target ketersediaan jam kerja ≥ 99%; backup database harian otomatis (mysqldump terjadwal). |
| NFR-04 | Ketahanan Mobile | Antrean offline untuk GPS dan foto; sinkronisasi otomatis. |
| NFR-05 | Kompatibilitas | Web: Chrome/Edge/Firefox terbaru, responsif (≥ 360 px); Mobile: Android 8.0+. |
| NFR-06 | Bahasa & Lokal | Antarmuka Bahasa Indonesia; tanggal `dd MMM yyyy`; mata uang `Rp 1.250.000`; zona waktu WIB. |
| NFR-07 | Kemudahan penggunaan | Supir dapat menyelesaikan alur DO tanpa pelatihan > 30 menit; target sentuh ≥ 48 dp; huruf terbaca di bawah sinar matahari (kontras ≥ 4.5:1). |
| NFR-08 | Auditabilitas | Perubahan penting dicatat: persetujuan akun, perubahan status DO/unit, verifikasi foto, cetak dokumen, koreksi data. |
| NFR-09 | Pemeliharaan | Kode terstruktur (controller tipis + service), migration berversi, seeder, dokumentasi sinkron. |
| NFR-10 | Penyimpanan | Foto di `storage/app/public`; kuota dan kebijakan retensi foto minimal 2 tahun. |
| NFR-11 | Pengujian | Test otomatis untuk RBAC, ACC akun, Auto-Lock, validasi 3 foto, validasi nomor kontainer. |

## 5.2 Keamanan

| ID | Kebutuhan |
|---|---|
| SEC-01 | Password di-hash (bcrypt/argon2), minimal 8 karakter, tidak pernah ditampilkan atau dikembalikan oleh API. |
| SEC-02 | Web memakai sesi aman (cookie HttpOnly, SameSite Lax, perlindungan CSRF); API memakai Laravel Sanctum Bearer token; token disimpan di `flutter_secure_storage`. |
| SEC-03 | **RBAC berlapis** (menu, route, policy, test) sesuai §2.6. Token supir tidak berlaku untuk route Web. |
| SEC-04 | **Akun `pending`/`rejected` tidak pernah menerima sesi/token.** |
| SEC-05 | Validasi input sisi server untuk seluruh formulir/endpoint (Form Request); perlindungan SQL Injection (Eloquent/binding), XSS (escape Blade), dan mass assignment (`$fillable`). |
| SEC-06 | Unggahan file divalidasi tipe (MIME) dan ukuran; nama file diacak; tidak mengeksekusi file unggahan. |
| SEC-07 | Pembatasan laju (rate limiting) pada login dan reset password. |
| SEC-08 | Supir hanya dapat membaca/mengubah DO miliknya; tarif dan data finansial tidak dikirim ke API supir. |
| SEC-09 | Lokasi dan foto supir hanya diakses pengguna Web berwenang (Super Admin/Admin). |
| SEC-10 | Komunikasi produksi wajib HTTPS; `.env`, kunci aplikasi, dan kredensial tidak dimasukkan ke repositori. |
| SEC-11 | Akun Super Admin awal dari seeder wajib diganti passwordnya saat login pertama; direkomendasikan minimal dua akun Super Admin untuk pemulihan. |
| SEC-12 | Privasi lokasi: pelacakan hanya aktif saat DO `dalam_perjalanan` dan supir diberi tahu lewat notifikasi layanan latar. |
| SEC-13 | Dokumen PDF tidak memuat data sensitif di luar kebutuhan (tarif tidak ada di Surat Jalan). |

## 5.3 Standar Visual & Aset

| Aspek | Ketentuan |
|---|---|
| Tema | **Biru Korporat**, light-mode cerah. **Dilarang** warna oranye/cokelat. |
| Warna utama | Primary Electric Blue `#2563EB` (hover `#1D4ED8`); Deep Corporate Navy `#0B1F3A`; Sky Blue `#0284C7` / `#38BDF8`; Soft Ice Blue `#EFF6FF` (border `#BFDBFE`). |
| Surface | Kanvas `#F1F5F9` / `#F8FAFC`; kartu `#FFFFFF` `rounded-2xl`; border `#E2E8F0`; teks utama `#0F172A`; teks sekunder `#64748B`. |
| Status | Aktif/Selesai `#10B981`; Pending/Menunggu `#F59E0B`; Dalam Perjalanan `#2563EB`; Terkunci/Maintenance `#EF4444`. |
| Tipografi | **Inter** untuk Web dan Mobile. |
| Layout Web | Sidebar putih bersih **tanpa toggle role** di pojok kiri bawah; 4 KPI pastel dengan grafik batang mini; banner sorotan ber-ilustrasi **truk kontainer**; donut chart; list ber-badge pill. |
| Layout Mobile | 15 layar, 390 x 844 px, grid presentasi 3 x 5. |
| Logo | Logo resmi PJL: `public/images/logo-pjl.png` (Web), `assets/images/logo_pjl.png` (Flutter); tampil di sidebar, Login, Splash/Welcome, kop Surat Jalan dan Invoice. **Tidak boleh dibuat ulang atau diubah.** |
| Ilustrasi | Truk kontainer; **tidak ada** ilustrasi/ikon QR Code. |
| Detail rinci | Lihat `design.md`. |

## 5.4 Kamus Data Ringkas (untuk `DATABASE.md`)

| Entitas | Atribut kunci | ENUM baku |
|---|---|---|
| `users` | name, email (unik), password, no_hp, role, status, approved_by, approved_at | role: `super_admin`, `admin`, `mekanik`, `supir`; status: `pending`, `active`, `rejected` |
| `drivers` | user_id, nomor_sim, masa_berlaku_sim, alamat, foto_profil, status_tugas | `standby`, `bertugas`, `nonaktif` |
| `units` | kode_unit, nomor_polisi (unik), merk, jenis_kendaraan, tahun, status | `tersedia`, `dalam_perjalanan`, `terkunci_servis` |
| `customers` | nama_perusahaan, pic_name, no_telp, email, alamat_penagihan, npwp | — |
| `delivery_orders` | nomor_do (unik), customer_id, driver_id, unit_id, nomor_kontainer (manual), ukuran_kontainer, nomor_segel, nomor_npe, catatan_muatan, lokasi_depo_asal, `depo_kembali` (nullable; fallback ke depo asal), lokasi_tujuan, tanggal_muat, tarif_pengiriman, status, waktu_mulai_gps, waktu_selesai, created_by | ukuran: `20ft`, `40ft`; status: `siap_berangkat`, `dalam_perjalanan`, `selesai`, `dibatalkan` |
| `do_photos` | delivery_order_id, tahap_foto, jenis_bukti, file_path, latitude, longitude, uploaded_at, verified_by, verified_at | 3 jenis bukti customer diunggah antara CP4 dan CP5 |
| `do_checkpoints` | delivery_order_id, kode_checkpoint, lokasi, latitude, longitude, checked_in_at, recorded_by | CP1–CP6 berurutan; CP1 dicatat saat start |
| `maintenances` | kode_servis, unit_id, mekanik_id, tanggal_masuk, tanggal_selesai, keluhan_kerusakan, total_biaya, status | `sedang_servis`, `selesai` |
| `maintenance_details` | maintenance_id, kategori, nama_item, qty, harga_satuan, subtotal | `sparepart`, `jasa` |
| `invoices` | nomor_invoice (unik), delivery_order_id, customer_id, tanggal_terbit, jatuh_tempo, total_tagihan, status_pembayaran | `belum_dibayar`, `lunas` |

## 5.5 Catatan Migrasi dari Draf Lama

Dokumen ini adalah **acuan utama** dan menggantikan draf-draf sebelumnya. Bila ada perbedaan, **PRD ini yang berlaku**. Berikut penyelarasan dari draf lama (`design.md` versi 1, serta `design.md`, `DATABASE.md`, `API_CONTRACT.md`, `AGENTS.md`, `TASKS.md` versi 2).

### 5.5.1 Penyelarasan Istilah & Nilai ENUM

| Aspek | Draf lama | Nilai baku (berlaku) |
|---|---|---|
| Nilai role Admin | `admin_operasional` (draf 1) | **`admin`** (label tampilan "Admin Operasional") |
| Nilai status akun | `PENDING`, `ACTIVE` (huruf besar) | **`pending`, `active`, `rejected`** (huruf kecil) |
| Status unit | `TERSEDIA`, `DIGUNAKAN`, `TERKUNCI` | **`tersedia`, `dalam_perjalanan`, `terkunci_servis`** |
| Status DO | `MENUNGGU`, `DALAM PERJALANAN`, `SELESAI` | **`siap_berangkat`, `dalam_perjalanan`, `selesai`, `dibatalkan`** |
| Status servis | `DIJADWALKAN`, `PROSES`, `SELESAI` | **`sedang_servis`, `selesai`** (tanpa status dijadwalkan pada v1.0) |
| Status invoice | `BELUM DIBAYAR`, `LUNAS`, `JATUH TEMPO` | **`belum_dibayar`, `lunas`** (jatuh tempo = indikator tampilan) |
| Nama tahap foto | "Depo ambil", dll. | **`ambil_depo`, `tiba_tujuan`, `kembali_depo`** |
| Pembuat DO | tidak tercatat | `created_by` wajib |

### 5.5.2 Perubahan Fungsional dari Draf Lama

| No | Perubahan | Dampak ke dokumen turunan |
|---|---|---|
| M-01 | **Registrasi Web untuk `admin` dan `mekanik`** (halaman Daftar Akun + ACC Super Admin) ditegaskan di PRD (FR-AUTH-01). `AGENTS.md` v2 tertulis "tanpa registrasi publik untuk Web". | Perbarui `AGENTS.md` §3 (Auth Web) dan tambah tugas "Halaman Daftar Akun Web" pada Fase 2 `TASKS.md`. Super Admin tidak dapat didaftarkan publik. |
| M-02 | **Wajib ACC berlaku untuk akun yang dibuat oleh Admin** di Master Supir (kecuali dibuat langsung oleh Super Admin). | Tegaskan di `DATABASE.md` §6.4 dan layar Master Supir (`design.md`). |
| M-03 | **Verifikasi foto** menjadi bagian resmi modul Live GPS (FR-VER) termasuk penolakan foto (P1) dan status "Terverifikasi Penuh". | Tambahkan notifikasi `photo_rejected` pada `API_CONTRACT.md` dan tugas verifikasi/penolakan di `TASKS.md` Fase 3.6. |
| M-04 | **Mekanik tidak melihat DO, Customer, Invoice**; Admin tidak mengakses Maintenance. Pada draf 1 `design.md`, Master Unit dapat dibaca Mekanik; di PRD ini Mekanik hanya melihat unit melalui Status Armada. | Sesuaikan matriks Master Unit di `design.md` §4.4. |
| M-05 | **Satu supir satu DO `dalam_perjalanan`** dan penanganan DO `siap_berangkat` yang unitnya terlanjur terkunci (FR-LOCK-04). | Tambahkan validasi di `API_CONTRACT.md` (`start`) dan tugas peringatan di `TASKS.md` Fase 3.8. |
| M-06 | **Surat Jalan** tidak memuat tarif; boleh dicetak sebagai draf saat nomor kontainer belum terisi (FR-SJ-06). | Pastikan template PDF di `design.md` §5 tidak menampilkan tarif. |
| M-07 | **Nomor kontainer** contoh format mencakup `TCNU8717061` (4 huruf + 7 angka); regex `^[A-Z]{4}\d{6,7}$` sudah mendukung. | Tidak ada perubahan skema. |
| M-08 | **Login sosial dihapus** pada seluruh layar mobile (draf referensi memiliki tombol Google/Facebook). | Konsisten di `design.md` layar 2–3. |
| M-09 | **Pelacakan GPS** hanya aktif pada DO `dalam_perjalanan`; retensi log 90 hari (P2). | Tambahkan jadwal pembersihan opsional pada `TASKS.md`. |
| M-10 | **Tabel pendukung**: `notifications` (bawaan Laravel), `personal_access_tokens` (Sanctum), `password_reset_tokens`; opsional `activity_logs` untuk audit (NFR-08). | Tambahkan `activity_logs` ke `DATABASE.md` bila audit diaktifkan. |

### 5.5.3 Urutan Penyusunan Dokumen Turunan

1. **`PRD.md`** (dokumen ini) — acuan kebutuhan.
2. `design.md` — UI/UX (sesuaikan butir M-04, M-06, M-08).
3. `DATABASE.md` — skema (sesuaikan butir M-02, M-10).
4. `API_CONTRACT.md` — kontrak API (sesuaikan butir M-03, M-05).
5. `AGENTS.md` — aturan Codex (sesuaikan butir M-01).
6. `TASKS.md` — checklist (sesuaikan butir M-01, M-03, M-05, M-09).

Setiap perubahan pada PRD wajib diikuti pembaruan dokumen turunan terkait dalam komit yang sama.

## 5.6 Risiko & Mitigasi

| ID | Risiko | Dampak | Mitigasi |
|---|---|---|---|
| R-01 | Supir mematikan GPS/izin lokasi | Data pelacakan hilang | Wajib izin saat Mulai Perjalanan; notifikasi layanan latar; indikator "Tidak ada sinyal" di Web |
| R-02 | Koneksi data lemah di jalan/pelabuhan | Foto & lokasi tertunda | Antrean offline & sinkronisasi otomatis |
| R-03 | Baterai ponsel cepat habis karena GPS | Pelacakan terputus | Interval 10–15 dtk, optimasi akurasi, saran powerbank |
| R-04 | Persetujuan Super Admin lambat | Pengguna baru tertahan | KPI-08, notifikasi lonceng & badge `pending`, minimal dua Super Admin |
| R-05 | Kesalahan input nomor kontainer | Dokumen salah | Validasi format, huruf kapital otomatis, konfirmasi sebelum Mulai Perjalanan |
| R-06 | Hosting XAMPP lokal mati/kehilangan data | Operasi terhenti | Backup harian, rencana migrasi ke hosting |
| R-07 | Foto menumpuk dan memenuhi penyimpanan | Disk penuh | Kompresi 1600 px, kebijakan retensi, pemantauan kapasitas |
| R-08 | Aturan RBAC bocor lewat URL langsung | Pelanggaran data | RBAC berlapis + test 403 |
| R-09 | Logo resmi belum tersedia saat pengembangan | Tampilan tidak final | Fallback "PJL"; peringatan ke pemilik |

## 5.7 Definition of Done Rilis 1.0

- [ ] Seluruh kebutuhan P0 pada Bab 3 terimplementasi dan lulus kriteria penerimaan (AC-*).
- [ ] Seluruh skenario Bab 4 (§4.4) teruji.
- [ ] RBAC teruji otomatis: Admin 403 pada Persetujuan Akun & Maintenance; Mekanik 403 pada DO/Customer/Invoice.
- [ ] Tidak ada fitur, ikon, paket, atau ilustrasi QR di Web maupun Mobile.
- [ ] Sidebar Web tanpa toggle role di pojok kiri bawah.
- [ ] Surat Jalan PDF dan Invoice PDF berkop logo resmi PJL; Surat Jalan memuat 3 kolom tanda tangan.
- [ ] 15 layar mobile sesuai `design.md` dengan tema Biru Korporat dan font Inter.
- [ ] Dokumen turunan telah diselaraskan sesuai §5.5.
- [ ] Panduan menjalankan proyek (XAMPP, `.env`, migrate/seed, `php artisan serve`, `flutter run`) tersedia.

---

*Akhir dokumen PRD.md — CV Putra Jaya Logistik (PJL).*
