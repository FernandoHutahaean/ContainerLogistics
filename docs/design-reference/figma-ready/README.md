# Wireframe Figma-ready

Paket ini menerjemahkan gambar referensi menjadi rancangan antarmuka untuk **CV Putra Jaya Logistik**. Gambar referensi lama adalah inspirasi visual saja, bukan spesifikasi alur. Rancangan ini tidak memakai QR Code: nomor kontainer dikonfirmasi manual, sedangkan supir mengaktifkan berbagi lokasi saat perjalanan.

## Berkas

- `admin-dashboard.svg`: ringkasan operasi, daftar perjalanan, dan panel lokasi terakhir.
- `admin-drivers.svg`: tabel CRUD supir dan contoh dialog tambah/edit dengan unggah foto profil.
- `driver-jobs.svg`: daftar tugas aplikasi supir.
- `driver-job-detail.svg`: detail tugas, konfirmasi nomor kontainer manual, dan kontrol berbagi lokasi.
- `design-tokens.json`: warna, tipografi, ukuran, dan radius sebagai acuan variables Figma.

SVG dirancang sebagai artboard modular dengan nama layer. Impor SVG ke Figma melalui drag-and-drop atau File > Place image, lalu ungroup bila perlu untuk mengubah elemen. Buat variables dari `design-tokens.json` secara manual. Paket ini bukan file `.fig` dan belum tersambung langsung ke akun Figma.

## Ukuran artboard

- Admin desktop: 1440 x 1000 px.
- Supir mobile: 390 x 844 px.
- Gunakan frame desktop responsif dengan sidebar yang dapat diciutkan; pada layar kecil, tabel memakai scroll horizontal atau berubah menjadi kartu.
- Gunakan SafeArea, target sentuh minimal 48 px, kontras status, serta state loading, kosong, offline, gagal, dan konflik saat implementasi.

## Batas tracking

Lokasi hanya dibagikan setelah supir mengaktifkan kontrolnya dan selama perjalanan aktif. Admin melihat waktu serta akurasi titik terakhir, bukan menganggap titik lama sebagai posisi langsung. Tracking latar belakang tidak dijanjikan oleh wireframe ini.
