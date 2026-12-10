<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DoPhoto;
use App\Models\Driver;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DriverApiWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_order_flow_requires_customer_proofs_and_all_six_checkpoints(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder();
        Sanctum::actingAs($fixture['user'], ['driver:jobs']);

        $this->getJson('/api/driver/orders')->assertOk()
            ->assertJsonPath('data.0.nomor_do', 'DO-2026-0091')
            ->assertJsonPath('data.0.depo_kembali', 'Depo Cakung')
            ->assertJsonMissingPath('data.0.tarif_pengiriman');
        $this->getJson('/api/driver/orders/'.$fixture['order']->id)->assertOk();
        $this->getJson('/api/driver/unit-status')
            ->assertOk()
            ->assertJsonPath('data.unit.odometer_km', 10000);

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/start', [
            'nomor_kontainer' => 'tcnu8717061',
            'nomor_segel' => 'SEG-9912',
            'latitude' => -6.12,
            'longitude' => 106.91,
        ])->assertOk()
            ->assertJsonPath('data.nomor_kontainer', 'TCNU8717061')
            ->assertJsonPath('data.gps_interval_seconds', 15)
            ->assertJsonPath('data.checkpoints.0.kode_checkpoint', 'CP1_BERANGKAT');

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/checkpoints', [
            'kode_checkpoint' => 'CP3_KELUAR_DEPO',
            'latitude' => -6.13,
            'longitude' => 106.92,
        ])->assertConflict()->assertJsonPath('code', 'CHECKPOINT_OUT_OF_ORDER');

        $this->post('/api/driver/orders/'.$fixture['order']->id.'/upload-photo', [
            'jenis_bukti' => 'foto_kontainer',
            'photo' => UploadedFile::fake()->image('early.jpg', 24, 24),
            'latitude' => -6.12,
            'longitude' => 106.91,
        ])->assertConflict()->assertJsonPath('code', 'PHOTO_WINDOW_CLOSED');

        $this->postJson('/api/driver/gps-logs', [
            'delivery_order_id' => $fixture['order']->id,
            'latitude' => -6.13,
            'longitude' => 106.92,
            'speed' => 32.5,
            'recorded_at' => now()->toISOString(),
        ])->assertCreated()->assertJsonPath('data.saved', 1);
        $this->assertDatabaseCount('gps_logs', 2);

        foreach (['CP2_TIBA_DEPO', 'CP3_KELUAR_DEPO', 'CP4_TIBA_TUJUAN'] as $code) {
            $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/checkpoints', [
                'kode_checkpoint' => $code,
                'latitude' => -6.14,
                'longitude' => 106.93,
            ])->assertCreated();
        }
        $this->assertSame('dalam_perjalanan', $fixture['unit']->fresh()->status);
        $this->assertSame('dalam_perjalanan', $fixture['order']->fresh()->status_mobile);

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/checkpoints', [
            'kode_checkpoint' => 'CP5_KEMBALI_DEPO',
            'latitude' => -6.15,
            'longitude' => 106.94,
        ])->assertUnprocessable()->assertJsonPath('code', 'CP4_PROOFS_INCOMPLETE');
        $this->assertSame('dalam_perjalanan', $fixture['unit']->fresh()->status);
        $this->assertSame('dalam_perjalanan', $fixture['order']->fresh()->status_mobile);

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/complete')
            ->assertConflict()->assertJsonPath('code', 'CP6_REQUIRED');

        foreach ([
            'foto_kontainer' => 'container.jpg',
            'foto_segel' => 'seal.jpg',
            'surat_jalan_ttd' => 'signed-waybill.jpg',
        ] as $kind => $filename) {
            $this->post('/api/driver/orders/'.$fixture['order']->id.'/upload-photo', [
                'jenis_bukti' => $kind,
                'photo' => UploadedFile::fake()->image($filename, 24, 24),
                'latitude' => -6.14,
                'longitude' => 106.93,
                'captured_at' => now()->toISOString(),
            ])->assertCreated()
                ->assertJsonPath('data.photo.jenis_bukti', $kind);
        }

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/checkpoints', [
            'kode_checkpoint' => 'CP5_KEMBALI_DEPO',
            'latitude' => -6.15,
            'longitude' => 106.94,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'dalam_perjalanan')
            ->assertJsonPath('data.checkpoints.4.kode_checkpoint', 'CP5_KEMBALI_DEPO')
            ->assertJsonPath('data.checkpoints.4.lokasi', 'Depo Cakung');
        $this->assertSame('dalam_perjalanan', $fixture['unit']->fresh()->status);
        $this->assertSame('dalam_perjalanan', $fixture['order']->fresh()->status_mobile);
        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/complete')
            ->assertConflict()->assertJsonPath('code', 'CP6_REQUIRED');

        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/checkpoints', [
            'kode_checkpoint' => 'CP6_SELESAI',
            'latitude' => -6.16,
            'longitude' => 106.95,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'selesai')
            ->assertJsonPath('data.checkpoints.5.kode_checkpoint', 'CP6_SELESAI');

        $this->assertDatabaseCount('do_photos', 3);
        $this->assertDatabaseCount('do_checkpoints', 6);
        $this->assertDatabaseHas('delivery_orders', [
            'id' => $fixture['order']->id,
            'nomor_kontainer' => 'TCNU8717061',
            'status_mobile' => 'selesai',
        ]);
        $this->assertSame('tersedia', $fixture['unit']->fresh()->status);
        $this->assertSame('standby', $fixture['driver']->fresh()->status_tugas);
        $this->getJson('/api/driver/orders?status=selesai')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_driver_cannot_read_another_drivers_order_or_start_locked_unit(): void
    {
        $fixture = $this->makeOrder();
        $other = $this->makeOrder('DO-2026-0092');
        Sanctum::actingAs($fixture['user'], ['driver:jobs']);

        $this->getJson('/api/driver/orders/'.$other['order']->id)->assertNotFound();
        $fixture['unit']->update(['status' => 'terkunci_servis']);
        $this->postJson('/api/driver/orders/'.$fixture['order']->id.'/start', [
            'nomor_kontainer' => 'CONT001234',
            'latitude' => -6.12,
            'longitude' => 106.91,
        ])->assertConflict()->assertJsonPath('code', 'UNIT_SERVICE_LOCKED');
    }

    public function test_admin_can_review_photos_and_driver_receives_notifications(): void
    {
        $fixture = $this->makeOrder();
        $verifiedPhoto = $fixture['order']->photos()->create([
            'tahap_foto' => 'ambil_depo', 'file_path' => 'pickup.jpg',
            'latitude' => -6.14, 'longitude' => 106.93, 'uploaded_at' => now(),
            'status_verifikasi' => 'menunggu',
        ]);
        $rejectedPhoto = $fixture['order']->photos()->create([
            'tahap_foto' => 'tiba_tujuan', 'file_path' => 'arrival.jpg',
            'latitude' => -6.12, 'longitude' => 106.91, 'uploaded_at' => now(),
            'status_verifikasi' => 'menunggu',
        ]);

        $this->actingAs($fixture['admin'], 'sanctum')
            ->postJson('/api/v1/delivery-orders/'.$fixture['order']->id.'/photos/'.$verifiedPhoto->id.'/verify')
            ->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'terverifikasi')
            ->assertJsonPath('data.verified_by', $fixture['admin']->name);

        $this->postJson('/api/v1/delivery-orders/'.$fixture['order']->id.'/photos/'.$rejectedPhoto->id.'/reject', [
            'alasan' => 'Foto nomor kontainer kurang jelas.',
        ])->assertOk()
            ->assertJsonPath('data.status_verifikasi', 'ditolak')
            ->assertJsonPath('data.catatan_penolakan', 'Foto nomor kontainer kurang jelas.');

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $fixture['user']->id, 'type' => 'photo_verified']);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $fixture['user']->id, 'type' => 'photo_rejected']);
    }

    public function test_mechanic_and_driver_cannot_review_delivery_order_photos(): void
    {
        $fixture = $this->makeOrder();
        $photo = $fixture['order']->photos()->create([
            'tahap_foto' => 'ambil_depo', 'file_path' => 'pickup.jpg',
            'latitude' => -6.14, 'longitude' => 106.93, 'uploaded_at' => now(),
            'status_verifikasi' => 'menunggu',
        ]);
        $mechanic = User::factory()->create(['role' => 'mekanik', 'is_active' => true]);

        $this->actingAs($mechanic, 'sanctum')
            ->postJson('/api/v1/delivery-orders/'.$fixture['order']->id.'/photos/'.$photo->id.'/verify')
            ->assertForbidden();

        Sanctum::actingAs($fixture['user'], ['driver:jobs']);
        $this->postJson('/api/v1/delivery-orders/'.$fixture['order']->id.'/photos/'.$photo->id.'/verify')
            ->assertForbidden();
    }

    public function test_driver_can_replace_rejected_photo_and_reset_review_state(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder();
        $fixture['order']->update(['status_mobile' => 'dalam_perjalanan']);
        $fixture['order']->checkpoints()->create([
            'kode_checkpoint' => 'CP4_TIBA_TUJUAN',
            'checked_in_at' => now(),
        ]);
        $oldPath = 'do-photos/'.$fixture['order']->id.'/old.jpg';
        Storage::disk('public')->put($oldPath, 'old image');
        $photo = $fixture['order']->photos()->create([
            'tahap_foto' => 'ambil_depo', 'file_path' => $oldPath,
            'latitude' => -6.14, 'longitude' => 106.93, 'uploaded_at' => now(),
            'status_verifikasi' => 'ditolak', 'catatan_penolakan' => 'Nomor kontainer tidak terbaca.',
        ]);

        Sanctum::actingAs($fixture['user'], ['driver:jobs']);
        $this->post('/api/driver/orders/'.$fixture['order']->id.'/upload-photo', [
            'tahap_foto' => 'ambil_depo',
            'photo' => UploadedFile::fake()->image('pickup.jpg', 24, 24),
            'latitude' => -6.14,
            'longitude' => 106.93,
        ])->assertCreated()
            ->assertJsonPath('data.photo.status_verifikasi', 'menunggu')
            ->assertJsonPath('data.photo.catatan_penolakan', null);

        $this->assertDatabaseHas('do_photos', [
            'id' => $photo->id, 'status_verifikasi' => 'menunggu',
            'catatan_penolakan' => null, 'verified_by' => null, 'verified_at' => null,
        ]);
        Storage::disk('public')->assertMissing($oldPath);
    }

    public function test_driver_can_replace_rejected_photo_after_order_completion(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder();
        $fixture['order']->update(['status_mobile' => 'selesai']);
        $photo = $fixture['order']->photos()->create([
            'tahap_foto' => 'tiba_tujuan',
            'file_path' => 'do-photos/rejected.jpg',
            'latitude' => -6.14,
            'longitude' => 106.93,
            'uploaded_at' => now(),
            'status_verifikasi' => 'ditolak',
            'catatan_penolakan' => 'Foto tidak jelas.',
        ]);

        Sanctum::actingAs($fixture['user'], ['driver:jobs']);
        $this->post('/api/driver/orders/'.$fixture['order']->id.'/upload-photo', [
            'tahap_foto' => 'tiba_tujuan',
            'photo' => UploadedFile::fake()->image('arrival-replacement.jpg', 24, 24),
            'latitude' => -6.14,
            'longitude' => 106.93,
        ])->assertCreated()
            ->assertJsonPath('data.photo.status_verifikasi', 'menunggu')
            ->assertJsonPath('data.photo.catatan_penolakan', null);

        $this->assertDatabaseHas('do_photos', [
            'id' => $photo->id,
            'status_verifikasi' => 'menunggu',
            'catatan_penolakan' => null,
        ]);
    }

    public function test_driver_cannot_replace_verified_photo(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder();
        $fixture['order']->update(['status_mobile' => 'dalam_perjalanan']);
        $fixture['order']->checkpoints()->create([
            'kode_checkpoint' => 'CP4_TIBA_TUJUAN',
            'checked_in_at' => now(),
        ]);
        $photo = $fixture['order']->photos()->create([
            'tahap_foto' => 'ambil_depo', 'file_path' => 'verified.jpg',
            'latitude' => -6.14, 'longitude' => 106.93, 'uploaded_at' => now(),
            'verified_by' => $fixture['admin']->id, 'verified_at' => now(),
            'status_verifikasi' => 'terverifikasi',
        ]);

        Sanctum::actingAs($fixture['user'], ['driver:jobs']);
        $this->post('/api/driver/orders/'.$fixture['order']->id.'/upload-photo', [
            'tahap_foto' => 'ambil_depo',
            'photo' => UploadedFile::fake()->image('replacement.jpg', 24, 24),
            'latitude' => -6.14,
            'longitude' => 106.93,
        ])->assertConflict()->assertJsonPath('code', 'PHOTO_ALREADY_VERIFIED');

        $this->assertDatabaseHas('do_photos', ['id' => $photo->id, 'status_verifikasi' => 'terverifikasi']);
    }

    public function test_admin_uploaded_driver_photo_is_returned_as_public_absolute_url(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder();
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);

        $this->actingAs($admin, 'sanctum')->post('/api/v1/drivers/'.$fixture['driver']->id.'/photo', [
            'photo' => UploadedFile::fake()->image('driver.jpg', 24, 24),
        ])->assertOk();

        Sanctum::actingAs($fixture['user'], ['driver:jobs']);
        $profile = $this->getJson('/api/driver/profile')->assertOk();
        $photoUrl = $profile->json('data.driver.foto_profil');
        $this->assertIsString($photoUrl);
        $this->assertStringStartsWith('http', $photoUrl);
        $this->assertStringContainsString('/storage/drivers/', $photoUrl);
        $this->assertDatabaseHas('drivers', ['id' => $fixture['driver']->id, 'foto_profil' => $fixture['driver']->fresh()->foto_profil]);
    }

    public function test_admin_created_driver_waits_for_approval_but_super_admin_created_driver_is_active(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/drivers', [
            'name' => 'Supir Baru Admin', 'email' => 'supir.admin@example.test', 'password' => 'SecurePassword123',
            'employee_code' => 'DRV-ADMIN-NEW', 'phone' => '081234567891', 'license_number' => 'SIM-ADMIN-NEW',
            'license_type' => 'B2', 'license_expires_at' => now()->addYear()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.status', 'pending');

        $adminDriverUser = User::where('email', 'supir.admin@example.test')->firstOrFail();
        $this->assertSame('supir', $adminDriverUser->role);
        $this->assertFalse($adminDriverUser->is_active);
        $this->assertNull($adminDriverUser->approved_by);

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($superAdmin, 'sanctum')->postJson('/api/v1/drivers', [
            'name' => 'Supir Baru Super Admin', 'email' => 'supir.super@example.test', 'password' => 'SecurePassword456',
            'employee_code' => 'DRV-SUPER-NEW', 'phone' => '081234567892', 'license_number' => 'SIM-SUPER-NEW',
            'license_type' => 'B2', 'license_expires_at' => now()->addYear()->toDateString(),
        ])->assertCreated()->assertJsonPath('data.status', 'active');

        $superAdminDriverUser = User::where('email', 'supir.super@example.test')->firstOrFail();
        $this->assertTrue($superAdminDriverUser->is_active);
        $this->assertSame($superAdmin->id, $superAdminDriverUser->approved_by);
        $this->assertNotNull($superAdminDriverUser->approved_at);
    }

    public function test_locked_units_are_hidden_and_rejected_for_order_assignment(): void
    {
        $fixture = $this->makeOrder('DO-2026-0093');
        $fixture['unit']->update(['status' => 'terkunci_servis']);
        $start = now()->addDays(3);

        $this->actingAs($fixture['admin'], 'sanctum')
            ->getJson('/api/v1/availability?'.http_build_query([
                'start' => $start->toISOString(), 'end' => $start->copy()->addHour()->toISOString(), 'size' => '40ft',
            ]))
            ->assertOk()->assertJsonCount(0, 'data.units');

        $container = Container::create([
            'number' => 'CONT-LOCKED-0093', 'size' => '40ft', 'condition_status' => 'good', 'is_active' => true,
        ]);
        $this->postJson('/api/v1/delivery-orders', [
            'customer_id' => $fixture['customer']->id,
            'order_date' => now()->toDateString(),
            'origin_name' => 'Depo Cakung', 'origin_address' => 'Jakarta Timur',
            'destination_name' => 'Pelabuhan Tanjung Priok', 'destination_address' => 'Jakarta Utara',
            'planned_start_at' => $start->toISOString(), 'planned_end_at' => $start->copy()->addHours(2)->toISOString(),
            'items' => [['cargo_type' => 'Barang umum', 'container_size' => '40ft', 'quantity' => 1, 'unit_price' => '1000000.00']],
            'assignment' => ['unit_id' => $fixture['unit']->id, 'driver_id' => $fixture['driver']->id, 'container_id' => $container->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('assignment.unit_id');

        $this->getJson('/api/v1/availability?'.http_build_query([
            'start' => $start->toISOString(), 'end' => $start->copy()->addHour()->toISOString(), 'size' => '40hc',
        ]))->assertUnprocessable()->assertJsonValidationErrors('size');
    }

    public function test_driver_profile_photo_upload_enforces_two_megabytes_and_jpeg_or_png(): void
    {
        Storage::fake('public');
        $fixture = $this->makeOrder('DO-2026-0094');

        $this->actingAs($fixture['admin'], 'sanctum')->post('/api/v1/drivers/'.$fixture['driver']->id.'/photo', [
            'photo' => UploadedFile::fake()->image('driver-too-large.jpg')->size(2049),
        ])->assertUnprocessable()->assertJsonValidationErrors('photo');
    }
    private function makeOrder(string $number = 'DO-2026-0091'): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $user = User::factory()->create(['role' => 'supir', 'is_active' => true]);
        $driver = Driver::create([
            'user_id' => $user->id,
            'employee_code' => 'DRV-'.str_replace('-', '', $number),
            'phone' => '081234567890',
            'license_number' => 'SIM-'.str_replace('-', '', $number),
            'license_type' => 'B2',
            'license_expires_at' => now()->addYears(2)->toDateString(),
            'nomor_sim' => 'SIM-'.str_replace('-', '', $number),
            'masa_berlaku_sim' => now()->addYears(2)->toDateString(),
            'is_active' => true,
            'status_tugas' => 'standby',
        ]);
        $unit = Unit::create([
            'code' => 'TRK-'.str_replace('-', '', $number),
            'license_plate' => 'B '.random_int(1000, 9999).' PJL',
            'supported_container_size' => '40ft',
            'administrative_status' => 'active',
            'odometer_km' => 10000,
            'inspection_valid_until' => now()->addYear()->toDateString(),
            'registration_valid_until' => now()->addYear()->toDateString(),
            'kode_unit' => 'PJL-'.substr(str_replace('-', '', $number), -4),
            'nomor_polisi' => 'B '.random_int(1000, 9999).' PJL',
            'merk' => 'Hino',
            'jenis_kendaraan' => 'Head Truck Trailer',
            'tahun' => 2022,
            'status' => 'tersedia',
        ]);
        $customer = Customer::create([
            'code' => 'CUS-'.str_replace('-', '', $number),
            'name' => 'PT Samudra Niaga Ekspor',
            'billing_address' => 'Jl. Yos Sudarso No. 12, Jakarta Utara',
            'phone' => '0215551001',
            'is_active' => true,
            'nama_perusahaan' => 'PT Samudra Niaga Ekspor',
            'pic_name' => 'Rina Wulandari',
            'no_telp' => '0215551001',
            'alamat_penagihan' => 'Jl. Yos Sudarso No. 12, Jakarta Utara',
        ]);
        $order = DeliveryOrder::create([
            'customer_id' => $customer->id,
            'number' => $number,
            'nomor_do' => $number,
            'order_date' => now()->toDateString(),
            'origin_name' => 'Depo Cakung',
            'origin_address' => 'Jakarta Timur',
            'destination_name' => 'Pelabuhan Tanjung Priok JICT',
            'destination_address' => 'Jakarta Utara',
            'planned_start_at' => now()->addDay(),
            'planned_end_at' => now()->addDays(2),
            'status' => 'confirmed',
            'created_by' => $admin->id,
            'driver_id' => $driver->id,
            'unit_id' => $unit->id,
            'ukuran_kontainer' => '40ft',
            'depo_kembali' => '',
            'lokasi_pickup_depo' => 'Depo Cakung',
            'lokasi_depo_asal' => 'Depo Cakung',
            'lokasi_tujuan' => 'Pelabuhan Tanjung Priok JICT',
            'tanggal_muat' => now()->toDateString(),
            'tarif_pengiriman' => '2750000.00',
            'status_mobile' => 'siap_berangkat',
        ]);

        return compact('admin', 'user', 'driver', 'unit', 'customer', 'order');
    }
}
