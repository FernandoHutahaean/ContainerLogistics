# API_CONTRACT.md — REST API Laravel Sanctum ↔ Flutter
## CV Putra Jaya Logistik (PJL) — Aplikasi Mobile Supir

---

## 1. Konvensi Umum

| Item | Nilai |
|---|---|
| Base URL (XAMPP lokal) | `http://{IP-LAN-PC}:8000/api` (Laravel dijalankan dengan `php artisan serve --host=0.0.0.0 --port=8000`) |
| Emulator Android | `http://10.0.2.2:8000/api` |
| Auth | Laravel Sanctum, **Bearer token** (`Authorization: Bearer {token}`) |
| Header wajib | `Accept: application/json` |
| Content-Type | `application/json` (kecuali upload: `multipart/form-data`) |
| Zona waktu | Timestamp server/API disimpan dalam UTC; konversi tampilan bisnis ke `Asia/Jakarta` (`2026-11-26T03:48:00Z` = `2026-11-26T10:48:00+07:00`) |
| Bahasa pesan | Bahasa Indonesia |
| Role | Semua endpoint `/api/driver/*` (kecuali register/login/forgot/reset) hanya untuk `role = supir` & `status = active` |

### 1.1 Format Respons Sukses
```json
{
  "status": "success",
  "message": "Berhasil.",
  "data": { }
}
```

### 1.2 Format Respons Error
```json
{
  "status": "error",
  "message": "Pesan ringkas.",
  "errors": { "field": ["Pesan validasi."] }
}
```

### 1.3 Kode HTTP Baku
| Kode | Arti |
|---|---|
| 200 | OK |
| 201 | Dibuat |
| 401 | Tidak terautentikasi / token tidak valid |
| 403 | Dilarang (akun pending/rejected, bukan supir, DO bukan milik supir) |
| 404 | Tidak ditemukan |
| 409 | Konflik status/aturan bisnis |
| 422 | Validasi gagal |
| 429 | Terlalu banyak percobaan |
| 500 | Kesalahan server |

### 1.4 Aturan Global
- **Zero QR Code:** tidak ada endpoint/field untuk hasil scan. `nomor_kontainer` selalu string manual, regex `^[A-Z]{4}\d{6,7}$` (server mengubah ke huruf kapital).
- **ACC Super Admin:** token **tidak pernah diterbitkan** untuk akun `pending` atau `rejected`.
- **Kepemilikan:** supir hanya dapat mengakses DO dengan `driver_id` miliknya (selain itu 403/404).
- **Rate limit:** login 5/menit per IP+email; endpoint lain 60/menit.

---

## 2. Auth

### 2.1 `POST /api/driver/register`
Mendaftarkan akun supir. Role dipaksa `supir`, status dipaksa **`pending`**.

Request:
```json
{
  "name": "Agus Setiawan",
  "email": "agus@pjl.test",
  "no_hp": "081234567890",
  "password": "Password123!",
  "password_confirmation": "Password123!"
}
```
Validasi: `name` required|max:150; `email` required|email|unique:users; `no_hp` required|max:20; `password` required|min:8|confirmed.

Respons 201:
```json
{
  "status": "pending_approval",
  "message": "Pendaftaran berhasil. Menunggu Persetujuan Super Admin.",
  "data": { "id": 6, "name": "Agus Setiawan", "email": "agus@pjl.test", "role": "supir", "status": "pending" }
}
```
Tidak ada token pada respons. Respons 422 untuk validasi gagal.

### 2.2 `POST /api/driver/login`
Request:
```json
{ "email": "budi@pjl.test", "password": "Password123!", "device_name": "android-pixel-7" }
```
Respons 200 (akun `active`):
```json
{
  "status": "success",
  "message": "Login berhasil.",
  "data": {
    "token": "1|abc123...",
    "token_type": "Bearer",
    "user": {
      "id": 4, "name": "Budi Santoso", "email": "budi@pjl.test",
      "no_hp": "081200000001", "role": "supir", "status": "active"
    }
  }
}
```
Respons **403 pending** (wajib persis):
```json
{ "status": "pending_approval", "message": "Menunggu Persetujuan Super Admin" }
```
Respons 403 rejected:
```json
{ "status": "rejected", "message": "Pendaftaran Anda ditolak. Hubungi Super Admin." }
```
Respons 401 kredensial salah:
```json
{ "status": "error", "message": "Email atau kata sandi salah." }
```
Respons 403 untuk role selain `supir`:
```json
{ "status": "error", "message": "Akun ini bukan akun supir." }
```
Urutan pengecekan server: kredensial → role → status (`pending` / `rejected`) → terbitkan token.

Perilaku Flutter: HTTP 403 dengan `status == "pending_approval"` ⇒ tampilkan **modal "Menunggu Persetujuan Super Admin"**.

### 2.3 `POST /api/driver/logout`
Header: Bearer. Menghapus token saat ini.
Respons 200:
```json
{ "status": "success", "message": "Logout berhasil.", "data": null }
```

### 2.4 `GET /api/driver/profile`
Respons 200:
```json
{
  "status": "success",
  "message": "Berhasil.",
  "data": {
    "id": 4,
    "name": "Budi Santoso",
    "email": "budi@pjl.test",
    "no_hp": "081200000001",
    "role": "supir",
    "status": "active",
    "driver": {
      "id": 1,
      "nomor_sim": "SIM-B2-110245",
      "masa_berlaku_sim": "2028-05-20",
      "alamat": "Jl. Raya Narogong, Bekasi",
      "status_tugas": "standby",
      "foto_profil": "http://192.168.1.10:8000/storage/drivers/budi-4f2a.jpg"
    }
  }
}
```
`foto_profil` adalah **URL absolut** dari foto JPG/PNG maksimal 2 MB yang diunggah Admin/Super Admin di Master Supir; `null` jika belum ada (Flutter menampilkan inisial). Supir tidak dapat mengubah foto lewat API.

### 2.5 Reset Password (pendukung layar 5)
Catatan implementasi: backend aktif memakai token reset Laravel pada field `token`, bukan kode enam digit pada draf request di bawah.
`POST /api/driver/forgot-password`
```json
{ "email": "budi@pjl.test" }
```
Respons 200 (selalu sama agar tidak membocorkan email terdaftar):
```json
{ "status": "success", "message": "Jika email terdaftar, instruksi reset kata sandi akan dikirim." }
```
`POST /api/driver/reset-password`
```json
{ "email": "budi@pjl.test", "token": "token-dari-email", "password": "PasswordBaru123!", "password_confirmation": "PasswordBaru123!" }
```
Respons 200: `{ "status": "success", "message": "Kata sandi berhasil diperbarui." }`. Token tidak valid atau kedaluwarsa menghasilkan HTTP 422.

---

## 3. Delivery Order & Foto

### 3.1 Objek `DeliveryOrder`
```json
{
  "id": 3,
  "nomor_do": "DO-2026-0003",
  "customer": { "id": 3, "nama_perusahaan": "PT Tirta Makmur Sejahtera", "pic_name": "Maya Sari", "no_telp": "022-5551003" },
  "unit": { "id": 1, "kode_unit": "PJL-01", "nomor_polisi": "B 9123 PJL" },
  "nomor_kontainer": null,
  "ukuran_kontainer": "40ft",
  "nomor_segel": null,
  "nomor_npe": null,
  "sumber_do": "perusahaan_pengirim",
  "no_do_perusahaan": "FWD-2026-0003",
  "nama_kapal": "KM Samudra",
  "tgl_tiba": "2026-11-23",
  "no_bl": "BL-1003",
  "no_aju": "AJU-1003",
  "external_do_url": "/driver/documents/delivery-orders/3/external?signature=SIGNED",
  "no_surat_jalan_pjl": "SJ-PJL-2026-0003",
  "status_sj_pjl": "terbit_ke_supir",
  "waybill_pdf_url": "/driver/documents/trips/9/waybill?signature=SIGNED",
  "catatan_muatan": "Barang pecah belah, hati-hati.",
  "lokasi_depo_asal": "Depo Marunda",
  "depo_kembali": "Depo Marunda",
  "lokasi_tujuan": "Bandung",
  "tanggal_muat": "2026-11-26",
  "status": "siap_berangkat",
  "waktu_mulai_gps": null,
  "waktu_selesai": null,
  "checkpoints": [],
  "photos_uploaded": 0,
  "photos_required": 3,
  "photos": []
}
```
Supir **tidak** menerima `tarif_pengiriman`.
`depo_kembali` berisi depo pengembalian; bila kosong, nilainya mengikuti `lokasi_pickup_depo` (atau depo asal pada data lama).
Respons tugas juga menyertakan `sumber_do`, `no_do_perusahaan`, `no_bl`, `no_aju`, `nama_kapal`, `tgl_tiba`, `no_surat_jalan_pjl`, dan `status_sj_pjl`. `external_do_url` tersedia bila DO pengirim dilampirkan (tautan bertanda tangan berlaku 7 hari); `waybill_pdf_url` tersedia setelah penugasan (tautan bertanda tangan berlaku 30 menit). Kedua tautan memakai route Web dashboard.

Objek `photos[]`:
Setiap objek juga menyertakan `status_verifikasi` (`menunggu`, `terverifikasi`, `ditolak`) dan `catatan_penolakan` yang dapat bernilai null.
```json
{
  "id": 11,
  "tahap_foto": "ambil_depo",
  "url": "http://192.168.1.10:8000/storage/do-photos/3/ambil_depo-1732590000.jpg",
  "latitude": -6.1234567,
  "longitude": 106.9876543,
  "uploaded_at": "2026-11-26T09:15:00+07:00",
  "verified": true,
  "verified_by": "Admin Operasional",
  "verified_at": "2026-11-26T11:00:00+07:00"
}
```

### 3.2 `GET /api/driver/orders`
Daftar DO milik supir. Query opsional:
| Param | Nilai | Default |
|---|---|---|
| `status` | `siap_berangkat`, `dalam_perjalanan`, `selesai`, `dibatalkan` (boleh dipisah koma) | aktif: `siap_berangkat,dalam_perjalanan` |
| `search` | nomor DO / customer | — |
| `page`, `per_page` | paginasi | 1, 15 |

Respons 200:
```json
{
  "status": "success",
  "message": "Berhasil.",
  "data": [ { "...DeliveryOrder ringkas..." } ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 15, "total": 1 }
}
```
Dipakai layar **Beranda**, **Daftar Penugasan DO**, dan **Riwayat Pengiriman** (`?status=selesai`).

### 3.3 `GET /api/driver/orders/{id}`
Respons 200: objek `DeliveryOrder` lengkap beserta `photos[]`. 404 jika bukan milik supir. Dipakai layar **Detail DO** dan **Detail Riwayat Terverifikasi**.

### 3.4 `POST /api/driver/orders/{id}/start`
Memulai perjalanan; **nomor kontainer diinput manual**.

Request:
```json
{
  "nomor_kontainer": "CONT001234",
  "nomor_segel": "SEG778801",
  "latitude": -6.1234567,
  "longitude": 106.9876543
}
```
Validasi: `nomor_kontainer` required|regex:`/^[A-Z]{4}\d{6,7}$/`; `nomor_segel` nullable|max:40; `latitude` required|numeric|between:-90,90; `longitude` required|numeric|between:-180,180.

Aturan server:
1. DO milik supir dan `status = siap_berangkat`, jika tidak ⇒ 409 *"DO tidak dapat dimulai."*
2. Unit DO tidak boleh `terkunci_servis` ⇒ 409 *"Unit sedang dalam servis bengkel."*
3. Supir tidak boleh punya DO `dalam_perjalanan` lain ⇒ 409.
4. Efek: `nomor_kontainer` tersimpan (huruf kapital), `status = dalam_perjalanan`, `waktu_mulai_gps = now()`, `units.status = dalam_perjalanan`, `drivers.status_tugas = bertugas`, simpan `gps_logs` pertama.

Respons 200:
```json
{
  "status": "success",
  "message": "Perjalanan dimulai. Auto-GPS aktif.",
  "data": { "...DeliveryOrder terbaru...", "gps_interval_seconds": 15 }
}
```
Respons 422 contoh:
```json
{ "status": "error", "message": "Data tidak valid.", "errors": { "nomor_kontainer": ["Format nomor kontainer tidak valid. Contoh: CONT001234"] } }
```

### 3.5 `POST /api/driver/orders/{id}/upload-photo`
Endpoint juga menerima penggantian foto berstatus `ditolak` setelah DO selesai; foto terverifikasi tetap terkunci.
`Content-Type: multipart/form-data`

| Field | Tipe | Aturan |
|---|---|---|
| `jenis_bukti` | string | required, `foto_kontainer` \| `foto_segel` \| `surat_jalan_ttd` |
| `tahap_foto` | string | kompatibilitas, `ambil_depo` \| `tiba_tujuan` \| `kembali_depo`; harus sesuai dengan `jenis_bukti` |
| `photo` | file | required, image jpg/jpeg/png, maks 5 MB |
| `latitude` | decimal | required |
| `longitude` | decimal | required |
| `captured_at` | datetime ISO 8601 | optional (default waktu server) |

Aturan: DO harus `dalam_perjalanan`, milik supir, dan sudah mencatat CP4 tetapi belum CP5. Ketiga bukti customer (foto kontainer, foto segel, Surat Jalan bertanda tangan penerima) wajib diunggah sebelum CP5. Unggah pada jenis bukti yang sudah ada = **mengganti** foto selama belum `verified`; jika sudah terverifikasi ⇒ 409 *"Foto sudah diverifikasi dan tidak dapat diganti."* Setelah unggah, server mengompres sisi terpanjang maks 1600 px.

Foto `ditolak` dapat diunggah ulang; unggahan baru mengubah status menjadi `menunggu` dan mengosongkan `catatan_penolakan`. Foto `terverifikasi` tidak dapat diganti dan menghasilkan HTTP 409 `PHOTO_ALREADY_VERIFIED`.

Respons 201:
```json
{
  "status": "success",
  "message": "Foto berhasil diunggah.",
  "data": {
    "photo": { "...objek photos[]..." },
    "photos_uploaded": 2,
    "photos_required": 3,
    "can_complete": false
  }
}
```

### 3.6 `POST /api/driver/orders/{id}/checkpoints`
Mencatat satu checkpoint berurutan beserta posisi GPS aktual. CP1 dicatat otomatis saat endpoint `start` berhasil.

| Field | Tipe | Aturan |
|---|---|---|
| `kode_checkpoint` | string | required, salah satu dari enam kode berikut |
| `latitude` | decimal | required, -90 sampai 90 |
| `longitude` | decimal | required, -180 sampai 180 |

Urutan: `CP1_BERANGKAT` (Berangkat dari Pool), `CP2_TIBA_DEPO` (Tiba di Depo Pengambilan), `CP3_KELUAR_DEPO` (Keluar Depo menuju Gudang Customer), `CP4_TIBA_TUJUAN` (Tiba dan bongkar di Gudang Customer), `CP5_KEMBALI_DEPO` (Kembali dan tiba di Depo Pengembalian), `CP6_SELESAI` (Selesai drop kontainer kosong di depo). CP1 dicatat otomatis saat `start`; checkpoint berikutnya harus berurutan. CP5 ditolak dengan 422 sampai tiga bukti customer lengkap.

Status unit tetap `dalam_perjalanan` pada CP4 dan CP5. Hanya CP6 yang mengubah DO menjadi `selesai`, unit menjadi `tersedia` (kecuali terkunci maintenance), dan supir menjadi `standby`. Checkpoint menyimpan GPS, memperbarui riwayat perjalanan, dan menyiarkan event lokasi/checkpoint.

### 3.7 `POST /api/driver/orders/{id}/complete`
Endpoint kompatibilitas/idempotensi; tidak lagi menyelesaikan DO langsung. DO milik supir harus sudah memiliki checkpoint `CP6_SELESAI`; tanpa CP6, server menjawab HTTP 409 `CP6_REQUIRED`. Setelah CP6, respons 200 mengembalikan DeliveryOrder selesai.
---

### 3.8 Review Foto Bukti (API Operasional)
Endpoint ini hanya untuk role `super_admin` dan `admin`; role `mekanik` dan `supir` mendapat 403.

- `GET /api/v1/delivery-orders/{deliveryOrder}/photos` mengembalikan foto beserta status dan alasan penolakan.
- `POST /api/v1/delivery-orders/{deliveryOrder}/photos/{photoId}/verify` memverifikasi foto `menunggu`, mengisi `verified_by`/`verified_at`, dan mengirim notifikasi `photo_verified` ke supir.
- `POST /api/v1/delivery-orders/{deliveryOrder}/photos/{photoId}/reject` menerima `alasan` wajib, menyimpan status `ditolak`, lalu mengirim notifikasi `photo_rejected` agar supir mengunggah ulang.
- Foto yang sudah diproses tidak dapat ditinjau ulang; server mengembalikan HTTP 409 `PHOTO_ALREADY_REVIEWED`.

### 3.9 Daftar Delivery Order Operasional (Web)
`GET /api/v1/delivery-orders` hanya tersedia untuk `super_admin` dan `admin`. Filter opsional dapat digabungkan: `status`, `date_from`, `date_to`, `customer_id`, `driver_id`, `search`, dan `per_page`. Rentang tanggal mencakup kedua tanggal; `driver_id` mencocokkan perjalanan pada item DO. Data tarif tetap hanya tersedia pada API operasional, bukan respons API supir.

### 3.10 Riwayat Maintenance Operasional (Web)
`GET /api/v1/maintenances` hanya tersedia untuk `super_admin` dan `mekanik`. Filter opsional `status`, `unit_id`, `date_from`, `date_to`, `category` (`sparepart` atau `jasa`), dan `per_page` dapat digabungkan. Rentang tanggal memfilter tanggal servis selesai.

`GET /api/v1/invoices/billable-sources` untuk role operasional juga menyertakan `photo_verification_complete` per perjalanan. Web menampilkan peringatan bila tiga foto bukti pada DO terkait belum seluruhnya terverifikasi; peringatan tidak mengubah aturan penerbitan invoice.

### 3.11 Ringkasan Dashboard Operasional (Web)
`GET /admin/dashboard-data?period=today|7d|30d` mengirim ringkasan untuk dashboard Web sesuai role dan rentang waktu. `revenue_chart` berisi jumlah DO, total invoice berstatus `lunas`, dan titik harian yang dipakai grafik pengiriman/pendapatan. `fleet_status` berisi jumlah unit per status untuk Admin Operasional dan Super Admin. Role Mekanik hanya menerima ringkasan bengkel; data invoice/pendapatan tidak dikirim.
## 4. GPS & Status

### 4.1 `POST /api/driver/gps-logs` (Auto-GPS Live)
Dikirim otomatis tiap `gps_interval_seconds` (10–15 dtk) selama DO `dalam_perjalanan`. Mendukung batch untuk sinkronisasi offline.

Request tunggal:
```json
{
  "delivery_order_id": 3,
  "latitude": -6.2000000,
  "longitude": 106.8166667,
  "speed": 42.5,
  "recorded_at": "2026-11-26T10:48:15+07:00"
}
```
Request batch:
```json
{
  "delivery_order_id": 3,
  "points": [
    { "latitude": -6.2, "longitude": 106.81, "speed": 40.1, "recorded_at": "2026-11-26T10:48:15+07:00" },
    { "latitude": -6.201, "longitude": 106.812, "speed": 41.0, "recorded_at": "2026-11-26T10:48:30+07:00" }
  ]
}
```
Aturan: DO harus `dalam_perjalanan` & milik supir; `unit_id` diambil dari DO; `recorded_at` tidak boleh > 5 menit di masa depan. Respons 201:
```json
{ "status": "success", "message": "Lokasi tersimpan.", "data": { "saved": 2 } }
```
Respons 409 bila DO tidak aktif: *"DO tidak sedang dalam perjalanan."* (Flutter berhenti mengirim).

### 4.2 `GET /api/driver/unit-status`
Objek `data.unit` menyertakan `odometer_km` untuk tampilan odometer pada aplikasi supir.
Status unit yang sedang/terakhir ditugaskan pada supir (layar **Status Armada**).
```json
{
  "status": "success",
  "message": "Berhasil.",
  "data": {
    "unit": {
      "id": 1, "kode_unit": "PJL-01", "nomor_polisi": "B 9123 PJL",
      "merk": "Hino", "jenis_kendaraan": "Head Truck Trailer", "tahun": 2020,
      "odometer_km": 10000,
      "status": "tersedia"
    },
    "servis_aktif": null,
    "riwayat_servis": [
      { "kode_servis": "SRV-2026-0002", "tanggal_masuk": "2026-11-10", "tanggal_selesai": "2026-11-12", "keluhan_kerusakan": "Ganti ban belakang", "status": "selesai" }
    ]
  }
}
```
Bila `unit.status = terkunci_servis`, `servis_aktif` berisi `{ "kode_servis", "keluhan_kerusakan", "tanggal_masuk" }`. `riwayat_servis` maks 3 terbaru. Biaya servis **tidak** dikirim ke supir.

### 4.3 `GET /api/driver/notifications`
Query: `page`, `per_page` (default 20), `unread=1` (opsional).
```json
{
  "status": "success",
  "message": "Berhasil.",
  "data": [
    {
      "id": "9b1f2c3e-....",
      "type": "do_assigned",
      "title": "DO Baru Ditugaskan",
      "body": "DO-2026-0003 • Depo Marunda → Bandung",
      "data": { "delivery_order_id": 3 },
      "read_at": null,
      "created_at": "2026-11-26T08:00:00+07:00"
    }
  ],
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1, "unread_count": 1 }
}
```
Nilai `type`: `do_assigned`, `account_approved`, `photo_verified`, `photo_rejected`, `sim_expiring`, `unit_locked`.

Pendukung:
- `POST /api/driver/notifications/{id}/read` → tandai dibaca.
- `POST /api/driver/notifications/read-all` → tandai semua dibaca.

---

## 5. Ringkasan Endpoint

| Method | Path | Auth | Layar Mobile |
|---|---|---|---|
| POST | `/api/driver/register` | — | 4 Daftar Akun |
| POST | `/api/driver/login` | — | 3 Login |
| POST | `/api/driver/forgot-password` | — | 5 Reset Password |
| POST | `/api/driver/reset-password` | — | 5 Reset Password |
| POST | `/api/driver/logout` | Bearer | 14 Profil |
| GET | `/api/driver/profile` | Bearer | 6 Beranda, 14 Profil |
| GET | `/api/driver/orders` | Bearer | 6, 7, 11 |
| GET | `/api/driver/orders/{id}` | Bearer | 8, 9, 10, 12 |
| POST | `/api/driver/orders/{id}/start` | Bearer | 8 Detail DO (mencatat CP1) |
| POST | `/api/driver/orders/{id}/checkpoints` | Bearer | Check-in CP2–CP6 |
| POST | `/api/driver/orders/{id}/upload-photo` | Bearer | 10 Unggah 3 Bukti Customer |
| POST | `/api/driver/orders/{id}/complete` | Bearer | 13 Kompatibilitas, wajib CP6 |
| POST | `/api/driver/gps-logs` | Bearer | 10 Live GPS |
| GET | `/api/driver/unit-status` | Bearer | 15 Status Armada |
| GET | `/api/driver/notifications` | Bearer | 13 Notifikasi |
| POST | `/api/driver/notifications/{id}/read` | Bearer | 13 |
| POST | `/api/driver/notifications/read-all` | Bearer | 13 |

---

## 6. Implementasi Laravel (Acuan)

`routes/api.php`
```php
use App\Http\Controllers\Api\Driver\{AuthController, OrderController, GpsController, UnitStatusController, NotificationController};

Route::prefix('driver')->group(function () {
    Route::post('register', [AuthController::class, 'register']);
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:5,1');
    Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('reset-password', [AuthController::class, 'resetPassword']);

    Route::middleware(['auth:sanctum', 'role:supir', 'account.active'])->group(function () {
        Route::post('logout', [AuthController::class, 'logout']);
        Route::get('profile', [AuthController::class, 'profile']);

        Route::get('orders', [OrderController::class, 'index']);
        Route::get('orders/{order}', [OrderController::class, 'show']);
        Route::post('orders/{order}/start', [OrderController::class, 'start']);
        Route::post('orders/{order}/checkpoints', [OrderController::class, 'checkInCheckpoint']);
        Route::post('orders/{order}/upload-photo', [OrderController::class, 'uploadPhoto']);
        Route::post('orders/{order}/complete', [OrderController::class, 'complete']);

        Route::post('gps-logs', [GpsController::class, 'store']);
        Route::get('unit-status', [UnitStatusController::class, 'show']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'readAll']);
        Route::post('notifications/{id}/read', [NotificationController::class, 'read']);
    });
});
```

Login (inti logika)
```php
public function login(Request $r)
{
    $r->validate(['email' => 'required|email', 'password' => 'required', 'device_name' => 'nullable|string']);
    $user = User::where('email', $r->email)->first();

    if (!$user || !Hash::check($r->password, $user->password)) {
        return response()->json(['status' => 'error', 'message' => 'Email atau kata sandi salah.'], 401);
    }
    if ($user->role !== 'supir') {
        return response()->json(['status' => 'error', 'message' => 'Akun ini bukan akun supir.'], 403);
    }
    if ($user->status === 'pending') {
        return response()->json(['status' => 'pending_approval', 'message' => 'Menunggu Persetujuan Super Admin'], 403);
    }
    if ($user->status === 'rejected') {
        return response()->json(['status' => 'rejected', 'message' => 'Pendaftaran Anda ditolak. Hubungi Super Admin.'], 403);
    }

    $token = $user->createToken($r->device_name ?? 'flutter')->plainTextToken;
    return response()->json([
        'status' => 'success', 'message' => 'Login berhasil.',
        'data' => ['token' => $token, 'token_type' => 'Bearer', 'user' => new UserResource($user)],
    ]);
}
```

Checkpoint dan penyelesaian DO
```php
Route::post('orders/{order}/checkpoints', [OrderController::class, 'checkInCheckpoint']);

// start mencatat CP1; checkpoint berikutnya wajib berurutan.
// CP5 ditolak sampai foto_kontainer, foto_segel, dan surat_jalan_ttd tersedia.
// CP4 dan CP5 mempertahankan unit dalam_perjalanan.
// CP6 mengubah DO ke selesai, melepas unit, dan mengembalikan supir ke standby.
// Endpoint complete hanya mengonfirmasi hasil CP6; tanpa CP6, respons 409 CP6_REQUIRED.
```

---

## 7. Integrasi Flutter (Acuan)

```dart
// lib/core/network/api_client.dart
final dio = Dio(BaseOptions(
  baseUrl: const String.fromEnvironment('API_BASE', defaultValue: 'http://10.0.2.2:8000/api'),
  headers: {'Accept': 'application/json'},
  connectTimeout: const Duration(seconds: 15),
));
// Interceptor: tambahkan Authorization Bearer dari flutter_secure_storage;
// 401 → hapus token & kembali ke Login.
```
Penanganan login:
```dart
try {
  final res = await dio.post('/driver/login', data: {...});
  // simpan token → ke Beranda
} on DioException catch (e) {
  if (e.response?.statusCode == 403 && e.response?.data['status'] == 'pending_approval') {
    showPendingApprovalDialog(context);   // Modal "Menunggu Persetujuan Super Admin"
  }
}
```
Auto-GPS: gunakan paket `geolocator` + `workmanager`/foreground service; kirim ke `/driver/gps-logs` tiap `gps_interval_seconds`; antrekan di penyimpanan lokal bila offline dan kirim sebagai `points[]` saat online. Unggah foto memakai `FormData.fromMap({ 'tahap_foto': ..., 'photo': await MultipartFile.fromFile(path), 'latitude': ..., 'longitude': ... })`.

---

## 8. Checklist Uji API

- [ ] Register → status `pending`, tidak ada token.
- [ ] Login `pending` → 403 `{"status":"pending_approval","message":"Menunggu Persetujuan Super Admin"}`.
- [ ] Login `rejected` → 403 `rejected`.
- [ ] Login `active` → token Sanctum.
- [ ] `profile.driver.foto_profil` berupa URL absolut foto unggahan Admin.
- [ ] `start` menolak nomor kontainer tidak sesuai regex; menolak unit `terkunci_servis`.
- [ ] `upload-photo` menolak tahap di luar enum; mengganti foto yang belum terverifikasi.
- [ ] Foto ditolak dapat diunggah ulang menjadi `menunggu`; foto terverifikasi tidak dapat diganti.
- [ ] Hanya `super_admin`/`admin` dapat meninjau foto; notifikasi verifikasi/penolakan sampai ke supir.
- [ ] CP1 otomatis dibuat saat start; CP2–CP6 menolak urutan checkpoint yang keliru.
- [ ] `gps-logs` menerima batch; menolak (409) bila DO tidak aktif.
- [ ] Supir tidak bisa mengakses DO supir lain.


---

## Pembaruan Kontrak API — Lokasi Koridor, Chat Real-Time, Laporan Kendala, & Duty Status

### 1. Master Lokasi Pelabuhan & Kawasan Industri
- `GET /api/locations` — Daftar pelabuhan & kawasan industri Jawa–Sumatra (digunakan Peta Live Web & Mobile).

### 2. Status Tugas Supir & Checkpoint Anti-Fake GPS
- `POST /api/driver/duty-status` — Ubah status tugas supir (`bertugas` | `standby` | `istirahat`).
- `POST /api/driver/orders/{id}/checkpoints` — Mendukung multipart `photo` (foto bukti ber-watermark), `accuracy_m`, `is_mock_location` (ditolak 422 bila `true`), dan `notes`. Otomatis mengirim `checkpoint_card` ke Chat Admin Operasional dan memancarkan event Reverb `ChatMessageSent`.

### 3. Chat 2 Arah Real-Time (Supir ↔ Admin Operasional)
- **Supir (Sanctum Bearer)**:
  - `GET /api/driver/chat/messages`
  - `POST /api/driver/chat/messages` (`message_type`: `text` | `image` | `location`, opsional `attachment` / `latitude` / `longitude`)
  - `POST /api/driver/chat/read`
- **Web Admin (`super_admin`, `admin`)**:
  - `GET /api/v1/chat/conversations`
  - `GET /api/v1/chat/conversations/{conversation}/messages`
  - `POST /api/v1/chat/conversations/{conversation}/messages`
  - `POST /api/v1/chat/conversations/{conversation}/read`

### 4. Laporan Kendala Unit & Bengkel Auto-Lock
- **Supir**: `POST /api/driver/unit-issues` (`category`, `severity`, `description`, opsional `photo`).
- **Mekanik & Super Admin**:
  - `GET /api/v1/unit-issues`
  - `PATCH /api/v1/unit-issues/{issue}` (ubah `status`, opsional `trigger_auto_lock: true`, dan perbarui `oli_pct` / `ban_pct` / `rem_pct`).
- **Reverb Events (`ShouldBroadcastNow`, Port `8081`)**: `chat.message.sent`, `vehicle.status.updated`, `vehicle.issue.reported`.
