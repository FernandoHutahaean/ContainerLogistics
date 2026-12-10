# DATABASE.md — Skema MySQL (XAMPP) & Laravel Migrations
## CV Putra Jaya Logistik (PJL)

> Database: **MySQL/MariaDB (XAMPP)**, engine `InnoDB`, charset `utf8mb4`, collation `utf8mb4_unicode_ci`.
> Framework: Laravel 11+ (PHP 8.2+). Runtime dan penyimpanan timestamp: `UTC`; zona bisnis/tampilan: `Asia/Jakarta`.

---

## 1. Setup Koneksi XAMPP

`backend-api/.env`
```env
APP_NAME="CV Putra Jaya Logistik"
APP_TIMEZONE=UTC
BUSINESS_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=db_container_logistics
DB_USERNAME=root
DB_PASSWORD=

SESSION_DRIVER=database
FILESYSTEM_DISK=public
```

Buat database lewat phpMyAdmin:
```sql
CREATE DATABASE db_container_logistics CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
```

Perintah awal:
```bash
php artisan migrate --force
php artisan db:seed --force
# Jangan gunakan migrate:fresh pada database berisi data.
php artisan storage:link
```

---

## 2. Ringkasan Relasi (ERD Teks)

```
users 1───1 drivers
users 1───* users            (approved_by → users.id)
customers 1───* delivery_orders
drivers   1───* delivery_orders
units     1───* delivery_orders
users     1───* delivery_orders   (created_by)
delivery_orders 1───* do_photos   (maks. 3, unik per tahap_foto)
delivery_orders 1───* gps_logs
units     1───* gps_logs
units     1───* maintenances
users     1───* maintenances      (mekanik_id)
maintenances 1───* maintenance_details
delivery_orders 1───1 invoices
customers 1───* invoices
users     1───* do_photos         (verified_by)
```

---

## 3. Daftar ENUM Baku

| Kolom | Nilai |
|---|---|
| `users.role` | `super_admin`, `admin`, `mekanik`, `supir` |
| `users.status` | `pending` (default), `active`, `rejected` |
| `drivers.status_tugas` | `standby`, `bertugas`, `nonaktif` |
| `units.status` | `tersedia`, `dalam_perjalanan`, `terkunci_servis` |
| `delivery_orders.ukuran_kontainer` | `20ft`, `40ft` |
| `delivery_orders.status` | `siap_berangkat`, `dalam_perjalanan`, `selesai`, `dibatalkan` |
| `do_photos.tahap_foto` | `ambil_depo`, `tiba_tujuan`, `kembali_depo` |
| `do_photos.status_verifikasi` | `menunggu`, `terverifikasi`, `ditolak` |
| `maintenances.status` | `sedang_servis`, `selesai` |
| `maintenance_details.kategori` | `sparepart`, `jasa` |
| `invoices.status_pembayaran` | `belum_dibayar`, `lunas` |

---

## 4. Spesifikasi Tabel

### 4.1 `users`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `name` | VARCHAR(150) | NOT NULL |
| `email` | VARCHAR(150) | **UNIQUE**, NOT NULL |
| `password` | VARCHAR(255) | NOT NULL (hash bcrypt) |
| `no_hp` | VARCHAR(20) | NULL |
| `role` | ENUM | NOT NULL, default `supir` |
| `status` | ENUM | NOT NULL, default **`pending`** |
| `approved_by` | BIGINT UNSIGNED | NULL, FK → `users.id` ON DELETE SET NULL |
| `approved_at` | TIMESTAMP | NULL |
| `remember_token` | VARCHAR(100) | NULL |
| `created_at`, `updated_at` | TIMESTAMP | |
Indeks: `idx_users_role_status (role, status)`.

### 4.2 `drivers`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `user_id` | BIGINT UNSIGNED | FK → `users.id` ON DELETE CASCADE, UNIQUE |
| `nomor_sim` | VARCHAR(30) | NOT NULL |
| `masa_berlaku_sim` | DATE | NOT NULL |
| `alamat` | TEXT | NULL |
| `foto_profil` | VARCHAR(255) | NULL — diunggah **Admin** di Master Supir, disinkronkan ke Mobile |
| `status_tugas` | ENUM | default `standby` |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.3 `units`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `kode_unit` | VARCHAR(30) | UNIQUE |
| `nomor_polisi` | VARCHAR(15) | **UNIQUE**, NOT NULL |
| `merk` | VARCHAR(80) | NOT NULL |
| `jenis_kendaraan` | VARCHAR(80) | NOT NULL (mis. Head Truck Trailer) |
| `tahun` | YEAR / SMALLINT | NOT NULL |
| `status` | ENUM | default `tersedia` |
| `created_at`, `updated_at` | TIMESTAMP | |
Indeks: `idx_units_status (status)`.

### 4.4 `customers`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `nama_perusahaan` | VARCHAR(180) | NOT NULL |
| `pic_name` | VARCHAR(120) | NOT NULL |
| `no_telp` | VARCHAR(20) | NOT NULL |
| `email` | VARCHAR(150) | NULL |
| `alamat_penagihan` | TEXT | NOT NULL |
| `npwp` | VARCHAR(25) | NULL |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.5 `delivery_orders`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `nomor_do` | VARCHAR(30) | **UNIQUE** (format `DO-YYYY-NNNN`) |
| `customer_id` | BIGINT UNSIGNED | FK → `customers.id` ON DELETE RESTRICT |
| `driver_id` | BIGINT UNSIGNED | FK → `drivers.id` ON DELETE RESTRICT |
| `unit_id` | BIGINT UNSIGNED | FK → `units.id` ON DELETE RESTRICT |
| `nomor_kontainer` | VARCHAR(15) | NULL sampai supir mengisi manual (**tanpa QR**) |
| `ukuran_kontainer` | ENUM | NOT NULL |
| `nomor_segel` | VARCHAR(40) | NULL |
| `nomor_npe` | VARCHAR(40) | NULL (ekspor/pelabuhan) |
| `catatan_muatan` | TEXT | NULL |
| `lokasi_depo_asal` | VARCHAR(200) | NOT NULL |
| `depo_kembali` | VARCHAR(150) | NULL; jika kosong gunakan `lokasi_pickup_depo`/depo asal |
| `lokasi_tujuan` | VARCHAR(255) | NOT NULL |
| `tanggal_muat` | DATE | NOT NULL |
| `tarif_pengiriman` | DECIMAL(15,2) | NOT NULL default 0 |
| `status` | ENUM | default `siap_berangkat` |
| `waktu_mulai_gps` | DATETIME | NULL |
| `waktu_selesai` | DATETIME | NULL |
| `created_by` | BIGINT UNSIGNED | FK → `users.id` ON DELETE RESTRICT |
| `created_at`, `updated_at` | TIMESTAMP | |
Indeks: `idx_do_status_tanggal (status, tanggal_muat)`, `idx_do_driver_status (driver_id, status)`.
Catatan: `nomor_kontainer` bersifat NULL saat DO dibuat Admin dan **wajib terisi** saat supir memanggil `start`.

Metadata DO perusahaan ditambahkan secara aditif pada `2026_11_29_000000_add_company_do_metadata_and_trip_waybills.php`; nilai lama tetap kompatibel.
| Kolom tambahan | Tipe | Aturan |
|---|---|---|
| `sumber_do` | ENUM | `perusahaan_pengirim` (default) atau `internal_pjl` |
| `lokasi_pickup_depo` | VARCHAR(200) | NULL; gudang/lap asal |
| `kota_tujuan` | VARCHAR(150) | NULL; kota/kawasan tujuan |
| `no_do_perusahaan` | VARCHAR(100) | NULL; nomor referensi pihak pengirim |
| `file_do_perusahaan` | VARCHAR(255) | NULL; berkas PDF/JPG/JPEG/PNG di disk `public` |
| `nama_kapal` | VARCHAR(120) | NULL |
| `tgl_tiba` | DATE | NULL |
| `no_bl`, `no_aju` | VARCHAR(100) | NULL |
| `party_kontainer` | VARCHAR(50) | NULL |
| `qty_packages` | INT UNSIGNED | NULL |
| `qty_metric_ton` | DECIMAL(10,2) | NULL |

### 4.6 `do_photos`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `delivery_order_id` | BIGINT UNSIGNED | FK → `delivery_orders.id` ON DELETE CASCADE |
| `tahap_foto` | ENUM | NOT NULL; kompatibilitas tiga slot foto lama |
| `jenis_bukti` | VARCHAR(32) | NULL untuk foto lama; `foto_kontainer`, `foto_segel`, `surat_jalan_ttd` |
| `file_path` | VARCHAR(255) | NOT NULL |
| `latitude` | DECIMAL(10,7) | NOT NULL |
| `longitude` | DECIMAL(10,7) | NOT NULL |
| `uploaded_at` | DATETIME | NOT NULL |
| `verified_by` | BIGINT UNSIGNED | NULL, FK → `users.id` ON DELETE SET NULL |
| `verified_at` | DATETIME | NULL |
| `status_verifikasi` | ENUM | NOT NULL, default `menunggu`, indeks |
| `catatan_penolakan` | TEXT | NULL; alasan dari Admin/Super Admin |
| `created_at`, `updated_at` | TIMESTAMP | |
Constraint: **UNIQUE (`delivery_order_id`, `tahap_foto`)** — satu foto per tahap (unggah ulang = ganti/update).

Unggah ulang setelah penolakan mengosongkan `catatan_penolakan` dan mengembalikan status menjadi `menunggu`; foto yang telah terverifikasi tidak bisa diganti.

### 4.7 `do_checkpoints`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `delivery_order_id` | BIGINT UNSIGNED | FK ke `delivery_orders.id`, ON DELETE CASCADE |
| `kode_checkpoint` | VARCHAR(32) | Unik per DO: CP1 sampai CP6 |
| `lokasi` | VARCHAR(180) | NULL |
| `latitude`, `longitude` | DECIMAL(10,7) | NULL untuk data migrasi lama |
| `checked_in_at` | DATETIME | Waktu check-in server |
| `recorded_by` | BIGINT UNSIGNED | FK ke `users.id`, ON DELETE SET NULL |
| `created_at`, `updated_at` | TIMESTAMP | |

Constraint unik (`delivery_order_id`, `kode_checkpoint`); indeks DO/waktu. CP1 dicatat saat mulai perjalanan, CP2–CP6 dicatat supir berurutan.

### 4.8 `gps_logs`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `delivery_order_id` | BIGINT UNSIGNED | FK → `delivery_orders.id` ON DELETE CASCADE |
| `unit_id` | BIGINT UNSIGNED | FK → `units.id` ON DELETE CASCADE |
| `latitude` | DECIMAL(10,7) | NOT NULL |
| `longitude` | DECIMAL(10,7) | NOT NULL |
| `speed` | DECIMAL(6,2) | NULL (km/jam) |
| `recorded_at` | DATETIME | NOT NULL |
Tanpa `timestamps` (tabel volume tinggi). Indeks: `idx_gps_do_time (delivery_order_id, recorded_at)`.

### 4.9 `maintenances`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `kode_servis` | VARCHAR(30) | UNIQUE (`SRV-YYYY-NNNN`) |
| `unit_id` | BIGINT UNSIGNED | FK → `units.id` ON DELETE RESTRICT |
| `mekanik_id` | BIGINT UNSIGNED | FK → `users.id` ON DELETE RESTRICT |
| `tanggal_masuk` | DATE | NOT NULL |
| `tanggal_selesai` | DATE | NULL |
| `keluhan_kerusakan` | TEXT | NOT NULL |
| `total_biaya` | DECIMAL(15,2) | default 0 |
| `status` | ENUM | default `sedang_servis` |
| `created_at`, `updated_at` | TIMESTAMP | |
Indeks: `idx_mt_unit_status (unit_id, status)`.

### 4.10 `maintenance_details`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `maintenance_id` | BIGINT UNSIGNED | FK → `maintenances.id` ON DELETE CASCADE |
| `kategori` | ENUM | `sparepart` / `jasa` |
| `nama_item` | VARCHAR(180) | NOT NULL |
| `qty` | INT UNSIGNED | default 1 |
| `harga_satuan` | DECIMAL(15,2) | NOT NULL |
| `subtotal` | DECIMAL(15,2) | NOT NULL (`qty * harga_satuan`) |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.11 `invoices`
| Kolom | Tipe | Aturan |
|---|---|---|
| `id` | BIGINT UNSIGNED PK AI | |
| `nomor_invoice` | VARCHAR(30) | **UNIQUE** (`INV-YYYY-NNNN`) |
| `delivery_order_id` | BIGINT UNSIGNED | FK → `delivery_orders.id` ON DELETE RESTRICT, UNIQUE |
| `customer_id` | BIGINT UNSIGNED | FK → `customers.id` ON DELETE RESTRICT |
| `tanggal_terbit` | DATE | NOT NULL |
| `jatuh_tempo` | DATE | NOT NULL |
| `total_tagihan` | DECIMAL(15,2) | NOT NULL |
| `status_pembayaran` | ENUM | default `belum_dibayar` |
| `created_at`, `updated_at` | TIMESTAMP | |

### 4.12 Atribut Surat Jalan pada `trips`
Penugasan perjalanan menyimpan identitas Surat Jalan PJL. Nomor diterbitkan saat assignment berhasil; data trip lama tetap NULL dan berstatus draft.
| Kolom tambahan | Tipe | Aturan |
|---|---|---|
| `no_surat_jalan_pjl` | VARCHAR(50) | NULL, UNIQUE; format `SJ-PJL-YYYY-NNNN` |
| `file_sj_pjl_pdf` | VARCHAR(255) | NULL; PDF hasil render di disk `public` |
| `status_sj_pjl` | ENUM | `draft` (default), `terbit_ke_supir`, `selesai_ttd` |

### 4.13 Tabel Pendukung Framework
| Tabel | Tujuan |
|---|---|
| `personal_access_tokens` | Laravel Sanctum (token Flutter); `php artisan install:api` |
| `notifications` | Notifikasi bawaan Laravel (`php artisan notifications:table`) untuk `GET /api/driver/notifications` |
| `password_reset_tokens` | Reset password |
| `sessions`, `cache`, `jobs` | Bawaan Laravel |

---

## 5. Laravel Migrations

Urutan file (penamaan timestamp ascending):
1. `0001_01_01_000000_create_users_table.php` (modifikasi bawaan)
2. `2026_01_01_000001_create_drivers_table.php`
3. `2026_01_01_000002_create_units_table.php`
4. `2026_01_01_000003_create_customers_table.php`
5. `2026_01_01_000004_create_delivery_orders_table.php`
6. `2026_01_01_000005_create_do_photos_table.php`
7. `2026_01_01_000006_create_gps_logs_table.php`
8. `2026_01_01_000007_create_maintenances_table.php`
9. `2026_01_01_000008_create_maintenance_details_table.php`
10. `2026_01_01_000009_create_invoices_table.php`

Migration aditif aktif `2026_11_26_010000_add_photo_verification_to_do_photos.php` menambah status verifikasi dan alasan penolakan tanpa menghapus data foto lama. Foto lama dengan `verified_at` terisi dimigrasikan menjadi `terverifikasi`.
Migration aditif `2026_11_26_020000_enforce_pjl_business_enums.php` memvalidasi seluruh nilai lama sebelum mengunci role, status akun, status unit/tugas, ukuran kontainer, tahap foto, kategori detail maintenance, dan status pembayaran sebagai ENUM MySQL.
Migration aditif `2026_11_29_000000_add_company_do_metadata_and_trip_waybills.php` menambah metadata DO perusahaan dan atribut Surat Jalan di `trips` tanpa menghapus data. `php artisan storage:link` mengekspos disk `public`; pastikan folder `storage/app/public/external-dos` dan `storage/app/public/waybills` tersedia.
Migration aditif `2026_11_30_000000_add_depot_return_and_delivery_checkpoints.php` menambah `depo_kembali`, jenis bukti, dan tabel `do_checkpoints`; DO aktif lama menerima checkpoint awal CP1.

### 5.1 users
```php
Schema::create('users', function (Blueprint $table) {
    $table->id();
    $table->string('name', 150);
    $table->string('email', 150)->unique();
    $table->string('password');
    $table->string('no_hp', 20)->nullable();
    $table->enum('role', ['super_admin', 'admin', 'mekanik', 'supir'])->default('supir');
    $table->enum('status', ['pending', 'active', 'rejected'])->default('pending');
    $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
    $table->timestamp('approved_at')->nullable();
    $table->rememberToken();
    $table->timestamps();
    $table->index(['role', 'status'], 'idx_users_role_status');
});
```

### 5.2 drivers
```php
Schema::create('drivers', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
    $table->string('nomor_sim', 30);
    $table->date('masa_berlaku_sim');
    $table->text('alamat')->nullable();
    $table->string('foto_profil')->nullable();
    $table->enum('status_tugas', ['standby', 'bertugas', 'nonaktif'])->default('standby');
    $table->timestamps();
});
```

### 5.3 units
```php
Schema::create('units', function (Blueprint $table) {
    $table->id();
    $table->string('kode_unit', 30)->unique();
    $table->string('nomor_polisi', 15)->unique();
    $table->string('merk', 80);
    $table->string('jenis_kendaraan', 80);
    $table->smallInteger('tahun')->unsigned();
    $table->enum('status', ['tersedia', 'dalam_perjalanan', 'terkunci_servis'])->default('tersedia');
    $table->timestamps();
    $table->index('status', 'idx_units_status');
});
```

### 5.4 customers
```php
Schema::create('customers', function (Blueprint $table) {
    $table->id();
    $table->string('nama_perusahaan', 180);
    $table->string('pic_name', 120);
    $table->string('no_telp', 20);
    $table->string('email', 150)->nullable();
    $table->text('alamat_penagihan');
    $table->string('npwp', 25)->nullable();
    $table->timestamps();
});
```

### 5.5 delivery_orders
```php
Schema::create('delivery_orders', function (Blueprint $table) {
    $table->id();
    $table->string('nomor_do', 30)->unique();
    $table->foreignId('customer_id')->constrained()->restrictOnDelete();
    $table->foreignId('driver_id')->constrained('drivers')->restrictOnDelete();
    $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
    $table->string('nomor_kontainer', 15)->nullable();   // input manual, TANPA QR
    $table->enum('ukuran_kontainer', ['20ft', '40ft']);
    $table->string('nomor_segel', 40)->nullable();
    $table->string('nomor_npe', 40)->nullable();
    $table->text('catatan_muatan')->nullable();
    $table->string('lokasi_depo_asal', 200);
    $table->string('lokasi_tujuan', 255);
    $table->date('tanggal_muat');
    $table->decimal('tarif_pengiriman', 15, 2)->default(0);
    $table->enum('status', ['siap_berangkat', 'dalam_perjalanan', 'selesai', 'dibatalkan'])->default('siap_berangkat');
    $table->dateTime('waktu_mulai_gps')->nullable();
    $table->dateTime('waktu_selesai')->nullable();
    $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
    $table->timestamps();
    $table->index(['status', 'tanggal_muat'], 'idx_do_status_tanggal');
    $table->index(['driver_id', 'status'], 'idx_do_driver_status');
});
```

### 5.6 do_photos
```php
Schema::create('do_photos', function (Blueprint $table) {
    $table->id();
    $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
    $table->enum('tahap_foto', ['ambil_depo', 'tiba_tujuan', 'kembali_depo']);
    $table->string('file_path');
    $table->decimal('latitude', 10, 7);
    $table->decimal('longitude', 10, 7);
    $table->dateTime('uploaded_at');
    $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
    $table->dateTime('verified_at')->nullable();
    $table->enum('status_verifikasi', ['menunggu', 'terverifikasi', 'ditolak'])->default('menunggu')->index();
    $table->text('catatan_penolakan')->nullable();
    $table->timestamps();
    $table->unique(['delivery_order_id', 'tahap_foto'], 'uq_do_photo_tahap');
});
```

### 5.7 gps_logs
```php
Schema::create('gps_logs', function (Blueprint $table) {
    $table->id();
    $table->foreignId('delivery_order_id')->constrained()->cascadeOnDelete();
    $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
    $table->decimal('latitude', 10, 7);
    $table->decimal('longitude', 10, 7);
    $table->decimal('speed', 6, 2)->nullable();
    $table->dateTime('recorded_at');
    $table->index(['delivery_order_id', 'recorded_at'], 'idx_gps_do_time');
});
```

### 5.8 maintenances
```php
Schema::create('maintenances', function (Blueprint $table) {
    $table->id();
    $table->string('kode_servis', 30)->unique();
    $table->foreignId('unit_id')->constrained()->restrictOnDelete();
    $table->foreignId('mekanik_id')->constrained('users')->restrictOnDelete();
    $table->date('tanggal_masuk');
    $table->date('tanggal_selesai')->nullable();
    $table->text('keluhan_kerusakan');
    $table->decimal('total_biaya', 15, 2)->default(0);
    $table->enum('status', ['sedang_servis', 'selesai'])->default('sedang_servis');
    $table->timestamps();
    $table->index(['unit_id', 'status'], 'idx_mt_unit_status');
});
```

### 5.9 maintenance_details
```php
Schema::create('maintenance_details', function (Blueprint $table) {
    $table->id();
    $table->foreignId('maintenance_id')->constrained()->cascadeOnDelete();
    $table->enum('kategori', ['sparepart', 'jasa']);
    $table->string('nama_item', 180);
    $table->unsignedInteger('qty')->default(1);
    $table->decimal('harga_satuan', 15, 2);
    $table->decimal('subtotal', 15, 2);
    $table->timestamps();
});
```

### 5.10 invoices
```php
Schema::create('invoices', function (Blueprint $table) {
    $table->id();
    $table->string('nomor_invoice', 30)->unique();
    $table->foreignId('delivery_order_id')->unique()->constrained()->restrictOnDelete();
    $table->foreignId('customer_id')->constrained()->restrictOnDelete();
    $table->date('tanggal_terbit');
    $table->date('jatuh_tempo');
    $table->decimal('total_tagihan', 15, 2);
    $table->enum('status_pembayaran', ['belum_dibayar', 'lunas'])->default('belum_dibayar');
    $table->timestamps();
});
```

---

## 6. Aturan Integritas & Logika Otomatis

### 6.1 Auto-Lock Unit Bengkel (Observer)
```php
// app/Observers/MaintenanceObserver.php
class MaintenanceObserver
{
    public function created(Maintenance $m): void
    {
        $m->unit()->update(['status' => 'terkunci_servis']);   // otomatis terkunci
    }

    public function updated(Maintenance $m): void
    {
        if ($m->wasChanged('status') && $m->status === 'selesai') {
            $m->unit()->update(['status' => 'tersedia']);       // buka kunci
            $m->updateQuietly(['tanggal_selesai' => $m->tanggal_selesai ?? now()->toDateString()]);
        }
    }
}
```
Guard sebelum membuat servis: tolak jika `units.status = 'dalam_perjalanan'` (pesan *"Unit sedang digunakan pada DO aktif."*).

### 6.2 Dropdown Unit pada Form DO
```php
Unit::where('status', 'tersedia')->orderBy('nomor_polisi')->get();
```
Validasi server pada `store`/`update` DO: `Rule::exists('units','id')->where('status','tersedia')`. Unit `terkunci_servis` **tidak boleh** lolos.

### 6.3 Total Servis
`maintenances.total_biaya = SUM(maintenance_details.subtotal)`; hitung ulang pada setiap simpan/hapus detail.

### 6.4 Approval Akun
Hanya `role = super_admin` yang boleh mengubah `users.status` dari `pending` → `active`/`rejected` dan mengisi `approved_by`, `approved_at`. Middleware login menolak `status != active`.

### 6.5 Penyelesaian DO
DO selesai hanya setelah seluruh checkpoint berurutan tercatat. CP1 otomatis saat mulai; tiga bukti customer (`foto_kontainer`, `foto_segel`, `surat_jalan_ttd`) wajib tersedia setelah CP4 dan sebelum CP5. Unit tetap `dalam_perjalanan` pada CP4 dan CP5. CP6 di depo pengembalian menetapkan DO `selesai`, waktu selesai, unit `tersedia` (kecuali unit sedang terkunci maintenance), dan supir `standby`. Endpoint `complete` lama hanya memverifikasi CP6, bukan menyelesaikan DO sendiri.
Saat `start`: `delivery_orders.status = dalam_perjalanan`, `waktu_mulai_gps = now()`, `units.status = dalam_perjalanan`, `drivers.status_tugas = bertugas`.

### 6.6 Validasi Nomor Kontainer
Regex `^[A-Z]{4}\d{6,7}$` (tanpa QR/scan).

---

## 7. Seeder Awal Bersih

`DatabaseSeeder` hanya menjalankan `CleanInitialSeeder`; `UserSeeder` meneruskan ke seeder yang sama. Seeder membuat tiga akun staf awal dan tidak mengisi data operasional/master. Seluruh tabel lain tetap kosong setelah `migrate:fresh --seed`.

| Nama | Email | Role | Status | Password awal |
|---|---|---|---|---|
| Super Admin PJL | `superadmin@pjl.local` | `super_admin` | aktif | `password123` |
| Admin Operasional | `admin@pjl.local` | `admin` | aktif | `password123` |
| Mekanik Bengkel | `mekanik@pjl.local` | `mekanik` | aktif | `password123` |

Semua akun wajib mengganti password saat login pertama. Admin dan Mekanik tercatat disetujui Super Admin. Akun Supir tidak dibuat oleh seeder; pendaftaran Supir tetap menunggu persetujuan Super Admin.

`db:seed` bersifat aditif dan tidak menghapus data yang sudah ada. Untuk reset penuh, jalankan `migrate:fresh --seed` hanya pada database lokal yang benar setelah memastikan target koneksi.
## 8. Query Referensi

Unit yang boleh dipilih di Form DO:
```sql
SELECT id, kode_unit, nomor_polisi FROM units WHERE status = 'tersedia';
```
Akun menunggu persetujuan:
```sql
SELECT id, name, email, role, created_at FROM users WHERE status = 'pending' ORDER BY created_at;
```
DO siap masuk checkpoint CP5 (semua bukti customer tersedia):
```sql
SELECT do.id FROM delivery_orders do
JOIN do_checkpoints cp ON cp.delivery_order_id = do.id
WHERE do.status_mobile = 'dalam_perjalanan'
  AND cp.kode_checkpoint = 'CP4_TIBA_TUJUAN'
  AND (SELECT COUNT(DISTINCT p.jenis_bukti) FROM do_photos p WHERE p.delivery_order_id = do.id) = 3;
```
Lokasi terakhir per DO aktif:
```sql
SELECT g.* FROM gps_logs g
JOIN (SELECT delivery_order_id, MAX(recorded_at) mx FROM gps_logs GROUP BY delivery_order_id) t
  ON t.delivery_order_id = g.delivery_order_id AND t.mx = g.recorded_at;
```


---

## Pembaruan Skema — Koridor Jawa–Sumatra, Chat Real-Time, & Laporan Kendala Unit

Migrasi: `backend-api/database/migrations/2026_12_09_000001_create_corridor_chat_and_vehicle_issues_tables.php`

### 1. Tabel `locations`
Master pelabuhan dan kawasan industri operasional Jawa–Sumatra (`island`: `jawa` | `sumatra`, `type`: `port` | `industrial_zone` | `depot`, `latitude`, `longitude`, `geofence_radius_m`). Diisi lewat `IndonesiaCorridorDemoSeeder`.

### 2. Tabel `chat_conversations` & `chat_messages`
- `chat_conversations`: `driver_id`, `delivery_order_id` (nullable), `unread_admin`, `unread_driver`, `last_message_at`.
- `chat_messages`: `conversation_id`, `sender_user_id`, `sender_role` (`driver` | `admin` | `system`), `message_type` (`text` | `image` | `location` | `checkpoint_card`), `body`, `attachment_path`, `metadata_json`, `read_at`.

### 3. Tabel `vehicle_issue_reports`
Laporan kendala armada dari supir ke Mekanik Bengkel: `unit_id`, `driver_id`, `category`, `severity` (`rendah` | `sedang` | `tinggi` | `kritis`), `description`, `photo_path`, `status` (`open` | `in_progress` | `resolved`), `auto_lock_triggered`, `handled_by`, `resolved_at`.

### 4. Kolom Tambahan pada `do_checkpoints` & `units`
- `do_checkpoints`: `accuracy_m`, `location_label`, `is_mock_location`, `proof_photo_path`, `notes`, `synced_at`.
- `units`: `oli_pct`, `ban_pct`, `rem_pct` (persentase kesehatan komponen 0–100).
