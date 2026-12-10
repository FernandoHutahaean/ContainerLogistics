<?php

namespace Database\Seeders;

use App\Enums\DeliveryCheckpoint;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Container;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DoCheckpoint;
use App\Models\Driver;
use App\Models\GpsLog;
use App\Models\Location;
use App\Models\Trip;
use App\Models\TripLocation;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class IndonesiaCorridorDemoSeeder extends Seeder
{
    public function run(): void
    {
        // 1. Master Lokasi & Pelabuhan Utama Jawa - Sumatra
        $locations = [
            ['code' => 'IDTPP', 'name' => 'Pelabuhan Tanjung Priok', 'island' => 'Jawa', 'type' => 'port', 'province' => 'DKI Jakarta', 'latitude' => -6.1045, 'longitude' => 106.8805, 'geofence_radius_m' => 1200],
            ['code' => 'IDCKR', 'name' => 'Kawasan Industri Cikarang / Karawang', 'island' => 'Jawa', 'type' => 'industrial', 'province' => 'Jawa Barat', 'latitude' => -6.2894, 'longitude' => 107.1422, 'geofence_radius_m' => 1500],
            ['code' => 'IDMRK', 'name' => 'Pelabuhan Merak', 'island' => 'Jawa', 'type' => 'port', 'province' => 'Banten', 'latitude' => -5.9304, 'longitude' => 105.9953, 'geofence_radius_m' => 1000],
            ['code' => 'IDSRG', 'name' => 'Pelabuhan Tanjung Emas', 'island' => 'Jawa', 'type' => 'port', 'province' => 'Jawa Tengah', 'latitude' => -6.9502, 'longitude' => 110.4259, 'geofence_radius_m' => 1200],
            ['code' => 'IDSUB', 'name' => 'Pelabuhan Tanjung Perak', 'island' => 'Jawa', 'type' => 'port', 'province' => 'Jawa Timur', 'latitude' => -7.2007, 'longitude' => 112.7327, 'geofence_radius_m' => 1500],
            ['code' => 'IDBKH', 'name' => 'Pelabuhan Bakauheni', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Lampung', 'latitude' => -5.8706, 'longitude' => 105.7525, 'geofence_radius_m' => 1000],
            ['code' => 'IDPJG', 'name' => 'Pelabuhan Panjang', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Lampung', 'latitude' => -5.4682, 'longitude' => 105.3182, 'geofence_radius_m' => 1200],
            ['code' => 'IDPLM', 'name' => 'Pelabuhan Boom Baru', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Sumatra Selatan', 'latitude' => -2.9781, 'longitude' => 104.7779, 'geofence_radius_m' => 1200],
            ['code' => 'IDDUM', 'name' => 'Pelabuhan Dumai', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Riau', 'latitude' => 1.6836, 'longitude' => 101.4488, 'geofence_radius_m' => 1200],
            ['code' => 'IDPDG', 'name' => 'Pelabuhan Teluk Bayur', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Sumatra Barat', 'latitude' => -0.9997, 'longitude' => 100.3712, 'geofence_radius_m' => 1200],
            ['code' => 'IDBLW', 'name' => 'Pelabuhan Belawan', 'island' => 'Sumatra', 'type' => 'port', 'province' => 'Sumatra Utara', 'latitude' => 3.7885, 'longitude' => 98.6879, 'geofence_radius_m' => 1500],
        ];

        foreach ($locations as $loc) {
            Location::query()->updateOrCreate(['code' => $loc['code']], [...$loc, 'is_active' => true]);
        }

        // 2. Pastikan Staf & Supir Demo (nando@pjl.local)
        $superAdmin = User::query()->where('role', 'super_admin')->first();
        $admin = User::query()->where('role', 'admin')->first() ?: $superAdmin;

        $driverUser = User::query()->firstOrCreate(['email' => 'nando@pjl.local'], [
            'name' => 'Nando',
            'no_hp' => '088336657',
            'password' => 'Desember_1613',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
            'approved_by' => $superAdmin?->id,
            'approved_at' => now(),
        ]);

        $driver = Driver::query()->firstOrCreate(['user_id' => $driverUser->id], [
            'employee_code' => 'DRV-PJL-042',
            'phone' => '088336657',
            'license_number' => 'SIM-B2-088336',
            'license_type' => 'B2 Umum',
            'license_expires_at' => now()->addYears(3)->toDateString(),
            'nomor_sim' => 'SIM-B2-088336',
            'masa_berlaku_sim' => now()->addYears(3)->toDateString(),
            'alamat' => 'Jl. Yos Sudarso No. 18, Tanjung Priok, Jakarta Utara',
            'status_tugas' => 'bertugas',
            'is_active' => true,
        ]);

        // 3. Armada Hino 500 B 9421 UYT & Armada Lintas Sumatra
        $unitJawa = Unit::query()->updateOrCreate(['license_plate' => 'B 9421 UYT'], [
            'code' => 'PJL-TRK-501',
            'kode_unit' => 'PJL-TRK-501',
            'nomor_polisi' => 'B 9421 UYT',
            'supported_container_size' => '40ft',
            'administrative_status' => 'active',
            'odometer_km' => 148250,
            'oli_pct' => 85,
            'ban_pct' => 90,
            'rem_pct' => 95,
            'merk' => 'Hino 500',
            'jenis_kendaraan' => 'Tractor Head 40 ft',
            'tahun' => 2023,
            'status' => 'dalam_perjalanan',
            'inspection_valid_until' => now()->addMonths(8)->toDateString(),
            'registration_valid_until' => now()->addYears(2)->toDateString(),
        ]);

        $unitSumatra = Unit::query()->updateOrCreate(['license_plate' => 'B 9824 PJL'], [
            'code' => 'PJL-TRK-502',
            'kode_unit' => 'PJL-TRK-502',
            'nomor_polisi' => 'B 9824 PJL',
            'supported_container_size' => '40ft',
            'administrative_status' => 'active',
            'odometer_km' => 203400,
            'oli_pct' => 80,
            'ban_pct' => 85,
            'rem_pct' => 92,
            'merk' => 'Fuso Fighter X',
            'jenis_kendaraan' => 'Tractor Head 40 ft',
            'tahun' => 2024,
            'status' => 'tersedia',
            'inspection_valid_until' => now()->addMonths(10)->toDateString(),
            'registration_valid_until' => now()->addYears(2)->toDateString(),
        ]);

        $container1 = Container::query()->firstOrCreate(['number' => 'PJLU4088210'], [
            'size' => '40ft',
            'condition_status' => 'good',
            'current_location' => 'Pelabuhan Tanjung Priok',
            'is_active' => true,
        ]);

        $container2 = Container::query()->firstOrCreate(['number' => 'PJLU4095120'], [
            'size' => '40ft',
            'condition_status' => 'good',
            'current_location' => 'Pelabuhan Tanjung Priok',
            'is_active' => true,
        ]);

        // 4. Customer Demo
        $custJawa = Customer::query()->firstOrCreate(['code' => 'CUST-MIK'], [
            'name' => 'PT Mitra Indokargo',
            'nama_perusahaan' => 'PT Mitra Indokargo',
            'pic_name' => 'Budi Santoso',
            'phone' => '021-89104422',
            'no_telp' => '021-89104422',
            'email' => 'ops@mitraindokargo.co.id',
            'billing_address' => 'Kawasan Industri Jababeka Blok K-12, Cikarang, Bekasi',
            'alamat_penagihan' => 'Kawasan Industri Jababeka Blok K-12, Cikarang, Bekasi',
            'is_active' => true,
        ]);

        $custSumatra = Customer::query()->firstOrCreate(['code' => 'CUST-SLN'], [
            'name' => 'PT Sumatra Logistik Nusantara',
            'nama_perusahaan' => 'PT Sumatra Logistik Nusantara',
            'pic_name' => 'Hendra Wijaya',
            'phone' => '0721-314455',
            'no_telp' => '0721-314455',
            'email' => 'dispatch@sumatralogistik.co.id',
            'billing_address' => 'Jl. Yos Sudarso Km 8, Pelabuhan Panjang, Bandar Lampung',
            'alamat_penagihan' => 'Jl. Yos Sudarso Km 8, Pelabuhan Panjang, Bandar Lampung',
            'is_active' => true,
        ]);

        // 5. DO-2026-0891 (Rute Aktif Jawa: Tanjung Priok -> Kawasan Industri Cikarang)
        $doJawa = DeliveryOrder::query()->firstOrCreate(['number' => 'DO-2026-0891'], [
            'nomor_do' => 'DO-2026-0891',
            'customer_id' => $custJawa->id,
            'driver_id' => $driver->id,
            'unit_id' => $unitJawa->id,
            'order_date' => now()->toDateString(),
            'tanggal_muat' => now()->toDateString(),
            'origin_name' => 'Pelabuhan Tanjung Priok',
            'lokasi_depo_asal' => 'Pelabuhan Tanjung Priok',
            'lokasi_pickup_depo' => 'Pelabuhan Tanjung Priok (JICT)',
            'depo_kembali' => 'Depo Empty Cikarang / Priok',
            'origin_address' => 'Jl. Raya Pelabuhan No. 9, Tanjung Priok, Jakarta Utara',
            'destination_name' => 'Kawasan Industri Cikarang',
            'lokasi_tujuan' => 'Kawasan Industri Cikarang',
            'kota_tujuan' => 'Cikarang, Jawa Barat',
            'destination_address' => 'Kawasan Industri Jababeka Blok K-12, Cikarang, Bekasi',
            'nomor_kontainer' => 'PJLU4088210',
            'ukuran_kontainer' => '40ft',
            'nomor_segel' => 'SL-992104',
            'nomor_npe' => 'NPE-2026-0891',
            'no_bl' => 'BL-TPP-88210',
            'no_aju' => 'AJU-00891',
            'nama_kapal' => 'KM Meratus Nusantara',
            'tgl_tiba' => now()->subDay()->toDateString(),
            'party_kontainer' => '1X40',
            'qty_packages' => 420,
            'qty_metric_ton' => 21.50,
            'sumber_do' => 'perusahaan_pengirim',
            'planned_start_at' => now()->subHours(3),
            'planned_end_at' => now()->addHours(5),
            'status' => 'in_progress',
            'status_mobile' => 'dalam_perjalanan',
            'waktu_mulai_gps' => now()->subHours(3),
            'version' => 1,
            'created_by' => $admin?->id,
            'notes' => 'Bongkar di Gate 3 Kawasan Industri Cikarang.',
            'catatan_muatan' => 'Bongkar di Gate 3 Kawasan Industri Cikarang.',
        ]);

        $itemJawa = $doJawa->items()->firstOrCreate(['cargo_type' => 'Komponen Otomotif & Kargo Industri'], [
            'container_size' => '40ft',
            'quantity' => 1,
            'unit_price' => 4250000,
        ]);

        $tripJawa = Trip::query()->firstOrCreate(['number' => 'TRP-2026-0891'], [
            'delivery_order_item_id' => $itemJawa->id,
            'unit_id' => $unitJawa->id,
            'driver_id' => $driver->id,
            'container_id' => $container1->id,
            'planned_start_at' => now()->subHours(3),
            'planned_end_at' => now()->addHours(5),
            'started_at' => now()->subHours(3),
            'status' => 'in_transit',
            'no_surat_jalan_pjl' => 'SJ-PJL-2026-0891',
            'status_sj_pjl' => 'terbit_ke_supir',
            'created_by' => $admin?->id,
            'version' => 1,
            'assignment_version' => 1,
        ]);

        // Seed 3 completed checkpoints on DO-2026-0891 so CP4 is next!
        $seedCps = [
            [DeliveryCheckpoint::DepartedPool->value, 'Pool CV Putra Jaya Logistik', -6.1045, 106.8805, now()->subHours(3), 'Berangkat dari Pool Tanjung Priok.'],
            [DeliveryCheckpoint::ArrivedPickupDepot->value, 'Pelabuhan Tanjung Priok (JICT)', -6.1062, 106.8831, now()->subHours(2)->subMinutes(15), 'Gate in depo Tanjung Priok selesai.'],
            [DeliveryCheckpoint::LeftPickupDepot->value, 'Tol Jakarta-Cikampek KM 24', -6.2450, 107.0150, now()->subHour(), 'Kontainer 40 ft keluar depo menuju Cikarang.'],
        ];
        foreach ($seedCps as [$code, $loc, $lat, $lng, $at, $note]) {
            DoCheckpoint::query()->firstOrCreate(
                ['delivery_order_id' => $doJawa->id, 'kode_checkpoint' => $code],
                [
                    'lokasi' => $loc,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy_m' => 8.0,
                    'is_mock_location' => false,
                    'notes' => $note,
                    'checked_in_at' => $at,
                    'synced_at' => $at,
                    'recorded_by' => $driverUser->id,
                ],
            );
        }

        if (! TripLocation::query()->where('trip_id', $tripJawa->id)->exists()) {
            foreach ($seedCps as [$code, $loc, $lat, $lng, $at]) {
                TripLocation::create([
                    'trip_id' => $tripJawa->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'accuracy_m' => 8,
                    'speed_kph' => 48,
                    'recorded_at' => $at,
                    'received_at' => $at,
                    'client_event_id' => (string) Str::uuid(),
                ]);
                GpsLog::create([
                    'delivery_order_id' => $doJawa->id,
                    'unit_id' => $unitJawa->id,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'speed' => 48,
                    'recorded_at' => $at,
                ]);
            }
        }

        // 6. DO-2026-0895 (Rute Lintas Jawa - Sumatra: Tanjung Priok -> Merak -> Bakauheni -> Pelabuhan Panjang / Palembang)
        $doSumatra = DeliveryOrder::query()->firstOrCreate(['number' => 'DO-2026-0895'], [
            'nomor_do' => 'DO-2026-0895',
            'customer_id' => $custSumatra->id,
            'driver_id' => $driver->id,
            'unit_id' => $unitSumatra->id,
            'order_date' => now()->toDateString(),
            'tanggal_muat' => now()->toDateString(),
            'origin_name' => 'Pelabuhan Tanjung Priok',
            'lokasi_depo_asal' => 'Pelabuhan Tanjung Priok',
            'lokasi_pickup_depo' => 'Pelabuhan Tanjung Priok',
            'depo_kembali' => 'Pelabuhan Panjang, Lampung',
            'origin_address' => 'Terminal Peti Kemas Koja, Tanjung Priok, Jakarta Utara',
            'destination_name' => 'Pelabuhan Panjang / Palembang',
            'lokasi_tujuan' => 'Pelabuhan Panjang / Boom Baru Palembang',
            'kota_tujuan' => 'Bandar Lampung / Palembang (Lintas Sumatra)',
            'destination_address' => 'Jl. Yos Sudarso Km 8, Pelabuhan Panjang, Bandar Lampung (Lanjut Tol Trans-Sumatra)',
            'nomor_kontainer' => 'PJLU4095120',
            'ukuran_kontainer' => '40ft',
            'nomor_segel' => 'SL-995401',
            'nomor_npe' => 'NPE-2026-0895',
            'no_bl' => 'BL-SUM-95120',
            'no_aju' => 'AJU-00895',
            'nama_kapal' => 'KM Tanto Express',
            'tgl_tiba' => now()->toDateString(),
            'party_kontainer' => '1X40',
            'qty_packages' => 600,
            'qty_metric_ton' => 24.00,
            'sumber_do' => 'perusahaan_pengirim',
            'planned_start_at' => now()->addHours(4),
            'planned_end_at' => now()->addDays(2),
            'status' => 'confirmed',
            'status_mobile' => 'siap_berangkat',
            'version' => 1,
            'created_by' => $admin?->id,
            'notes' => 'Rute lintas pulau: Tanjung Priok → Pelabuhan Merak → Penyeberangan Selat Sunda → Bakauheni → Pelabuhan Panjang / Palembang.',
            'catatan_muatan' => 'Rute lintas pulau via Merak–Bakauheni & Tol Trans-Sumatra.',
        ]);

        $itemSumatra = $doSumatra->items()->firstOrCreate(['cargo_type' => 'Material Logistik & Distribusi Sumatra'], [
            'container_size' => '40ft',
            'quantity' => 1,
            'unit_price' => 14500000,
        ]);

        Trip::query()->firstOrCreate(['number' => 'TRP-2026-0895'], [
            'delivery_order_item_id' => $itemSumatra->id,
            'unit_id' => $unitSumatra->id,
            'driver_id' => $driver->id,
            'container_id' => $container2->id,
            'planned_start_at' => now()->addHours(4),
            'planned_end_at' => now()->addDays(2),
            'status' => 'assigned',
            'no_surat_jalan_pjl' => 'SJ-PJL-2026-0895',
            'status_sj_pjl' => 'terbit_ke_supir',
            'created_by' => $admin?->id,
            'version' => 1,
            'assignment_version' => 1,
        ]);

        // 7. Starter Chat Conversation
        $conversation = ChatConversation::query()->firstOrCreate(
            ['driver_id' => $driver->id],
            ['delivery_order_id' => $doJawa->id, 'last_message_at' => now()],
        );

        if (! $conversation->messages()->exists()) {
            ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $admin?->id,
                'sender_role' => 'admin',
                'message_type' => 'text',
                'body' => 'Pagi Pak Nando, posisi DO-2026-0891 sudah sampai Kawasan Industri Cikarang?',
                'created_at' => now()->subMinutes(15),
            ]);
            ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $driverUser->id,
                'sender_role' => 'driver',
                'message_type' => 'text',
                'body' => 'Sudah Pak, sedang antre masuk gate 3 untuk bongkar.',
                'read_at' => now()->subMinutes(10),
                'created_at' => now()->subMinutes(12),
            ]);
            ChatMessage::create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $admin?->id,
                'sender_role' => 'admin',
                'message_type' => 'text',
                'body' => 'Siap Pak, nanti langsung unggah foto bukti checkpoint & surat jalan ya.',
                'created_at' => now()->subMinutes(8),
            ]);
        }
    }
}
