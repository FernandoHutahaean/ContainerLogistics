<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\Driver;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DeliveryOrderDispatchTest extends TestCase
{
    use RefreshDatabase;

    private function createStaff(string $role): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
        ]);
    }

    private function createOrder(User $creator, string $size = '40ft', string $cargoType = 'SLE1S 70 (Isotank Kosong)'): array
    {
        $customer = Customer::create([
            'code' => 'CUST-'.Str::upper(Str::random(4)),
            'name' => 'PT Customer Dispatch',
            'nama_perusahaan' => 'PT Customer Dispatch',
            'billing_address' => 'Jakarta Utara',
            'alamat_penagihan' => 'Jakarta Utara',
            'phone' => '0215551234',
            'pic_name' => 'PIC Uji',
            'is_active' => true,
        ]);

        $order = DeliveryOrder::create([
            'customer_id' => $customer->id,
            'number' => 'DO-2026-'.random_int(1000, 9999),
            'order_date' => '2026-12-21',
            'origin_name' => 'UTC 1',
            'origin_address' => 'Tanjung Priok',
            'destination_name' => 'Jakarta Utara',
            'destination_address' => 'Cilincing',
            'planned_start_at' => '2026-12-22 02:22:00',
            'planned_end_at' => '2026-12-23 02:22:00',
            'status' => 'confirmed',
            'ukuran_kontainer' => $size,
            'version' => 2,
            'created_by' => $creator->id,
        ]);

        $item = $order->items()->create([
            'cargo_type' => $cargoType,
            'container_size' => $size,
            'quantity' => 1,
            'unit_price' => 3500000,
        ]);

        return [$order, $item, $customer];
    }

    private function createUsableResources(string $size = '40ft', string $suffix = '01'): array
    {
        $unit = Unit::create([
            'code' => 'TRK-'.$suffix,
            'kode_unit' => 'TRK-'.$suffix,
            'license_plate' => 'B 94'.$suffix.' PJL',
            'nomor_polisi' => 'B 94'.$suffix.' PJL',
            'supported_container_size' => $size,
            'merk' => 'Hino 500',
            'jenis_kendaraan' => 'Tractor Head',
            'tahun' => 2024,
            'odometer_km' => 12000,
            'status' => 'tersedia',
            'administrative_status' => 'active',
            'inspection_valid_until' => '2028-12-31',
            'registration_valid_until' => '2028-12-31',
        ]);

        $driverUser = User::factory()->create([
            'name' => 'Supir '.$suffix,
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        $driver = Driver::create([
            'user_id' => $driverUser->id,
            'employee_code' => 'DRV-'.$suffix,
            'phone' => '08120000'.$suffix,
            'license_number' => 'SIM-B2-'.$suffix,
            'nomor_sim' => 'SIM-B2-'.$suffix,
            'license_type' => 'B2 Umum',
            'license_expires_at' => '2028-12-31',
            'masa_berlaku_sim' => '2028-12-31',
            'status_tugas' => 'standby',
            'is_active' => true,
        ]);

        $container = Container::create([
            'number' => 'PRKU62407'.$suffix,
            'size' => $size,
            'condition_status' => 'good',
            'current_location' => 'UTC 1',
            'is_active' => true,
        ]);

        return [$unit, $driver, $container];
    }

    public function test_availability_handles_active_driver_with_null_sim_expiry_for_both_roles(): void
    {
        $driverUser = User::factory()->create([
            'name' => 'Supir Daftar Mobile',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
        ]);

        // Mimics mobile self-registration approved by Super Admin without SIM expiry filled yet
        $driver = Driver::create([
            'user_id' => $driverUser->id,
            'phone' => '081299990001',
            'employee_code' => null,
            'license_number' => null,
            'license_type' => null,
            'license_expires_at' => null,
            'masa_berlaku_sim' => null,
            'status_tugas' => 'standby',
            'is_active' => true,
        ]);

        $query = http_build_query([
            'start' => '2026-12-22T02:22:00.000Z',
            'end' => '2026-12-23T02:22:00.000Z',
            'size' => '40ft',
        ]);

        foreach (['admin', 'super_admin'] as $role) {
            $actor = $this->createStaff($role);

            $response = $this->actingAs($actor, 'sanctum')->getJson('/api/v1/availability?'.$query);
            $response->assertOk()
                ->assertJsonStructure(['data' => ['units', 'drivers', 'containers']]);

            $driverRow = collect($response->json('data.drivers'))->firstWhere('id', $driver->id);
            $this->assertNotNull($driverRow);
            $this->assertFalse($driverRow['available']);
            $this->assertStringContainsString('SIM', $driverRow['reason']);
        }
    }

    public function test_delivery_orders_page_and_api_work_for_both_roles_and_empty_availability_returns_200(): void
    {
        $admin = $this->createStaff('admin');
        $superAdmin = $this->createStaff('super_admin');
        $this->createOrder($admin, '40ft');

        foreach ([$admin, $superAdmin] as $actor) {
            $this->actingAs($actor, 'web')->get('/admin/delivery-orders')->assertOk();
            $this->actingAs($actor, 'sanctum')->getJson('/api/v1/delivery-orders?page=1&per_page=25')
                ->assertOk()
                ->assertJsonCount(1, 'data');

            // No units/drivers/containers for 20ft -> must return 200 with empty arrays, never 500
            $empty = $this->actingAs($actor, 'sanctum')->getJson('/api/v1/availability?'.http_build_query([
                'start' => '2026-12-22T02:22:00.000Z',
                'end' => '2026-12-23T02:22:00.000Z',
                'size' => '20ft',
            ]));
            $empty->assertOk()
                ->assertJsonPath('data.units', [])
                ->assertJsonPath('data.drivers', [])
                ->assertJsonPath('data.containers', []);
        }
    }

    public function test_availability_and_assignment_support_20ft_40ft_conflict_detection_and_dispatch_for_both_roles(): void
    {
        $admin = $this->createStaff('admin');
        $superAdmin = $this->createStaff('super_admin');

        [$order40, $item40] = $this->createOrder($admin, '40ft');
        [$unit40, $driver40, $container40] = $this->createUsableResources('40ft', '40');
        [$order20, $item20] = $this->createOrder($superAdmin, '20ft', 'General Cargo 20ft');
        [$unit20, $driver20, $container20] = $this->createUsableResources('20ft', '20');

        // Also add a driver with masa_berlaku_sim filled while license_expires_at is null
        $fallbackUser = User::factory()->create([
            'name' => 'Supir Fallback SIM',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $fallbackDriver = Driver::create([
            'user_id' => $fallbackUser->id,
            'phone' => '081299990002',
            'license_expires_at' => null,
            'masa_berlaku_sim' => '2028-12-31',
            'status_tugas' => 'standby',
            'is_active' => true,
        ]);

        // Admin dispatches 40ft Isotank order
        $avail40 = $this->actingAs($admin, 'sanctum')->getJson('/api/v1/availability?'.http_build_query([
            'start' => '2026-12-22T02:22:00.000Z',
            'end' => '2026-12-23T02:22:00.000Z',
            'size' => '40ft',
        ]))->assertOk();
        $this->assertTrue(collect($avail40->json('data.units'))->firstWhere('id', $unit40->id)['available']);
        $this->assertTrue(collect($avail40->json('data.drivers'))->firstWhere('id', $driver40->id)['available']);
        $this->assertTrue(collect($avail40->json('data.drivers'))->firstWhere('id', $fallbackDriver->id)['available']);
        $this->assertTrue(collect($avail40->json('data.containers'))->firstWhere('id', $container40->id)['available']);

        $this->actingAs($admin, 'sanctum')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/delivery-order-items/'.$item40->id.'/assignments', [
                'unit_id' => $unit40->id,
                'driver_id' => $driver40->id,
                'container_id' => $container40->id,
                'planned_start_at' => '2026-12-22T02:22:00.000Z',
                'planned_end_at' => '2026-12-23T02:22:00.000Z',
                'expected_do_version' => $order40->version,
            ])->assertCreated();

        // Overlapping check for 40ft marks assigned unit/driver/container unavailable with reason
        $conflict40 = $this->actingAs($superAdmin, 'sanctum')->getJson('/api/v1/availability?'.http_build_query([
            'start' => '2026-12-22T05:00:00.000Z',
            'end' => '2026-12-23T05:00:00.000Z',
            'size' => '40ft',
        ]))->assertOk();
        $this->assertFalse(collect($conflict40->json('data.units'))->firstWhere('id', $unit40->id)['available']);
        $this->assertFalse(collect($conflict40->json('data.drivers'))->firstWhere('id', $driver40->id)['available']);
        $this->assertFalse(collect($conflict40->json('data.containers'))->firstWhere('id', $container40->id)['available']);

        // Super Admin dispatches 20ft order with fallback driver
        $this->actingAs($superAdmin, 'sanctum')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/delivery-order-items/'.$item20->id.'/assignments', [
                'unit_id' => $unit20->id,
                'driver_id' => $fallbackDriver->id,
                'container_id' => $container20->id,
                'planned_start_at' => '2026-12-22T02:22:00.000Z',
                'planned_end_at' => '2026-12-23T02:22:00.000Z',
                'expected_do_version' => $order20->version,
            ])->assertCreated();
    }

    public function test_assignment_rejects_driver_with_null_sim_expiry_with_409_not_500(): void
    {
        $admin = $this->createStaff('admin');
        [$order, $item] = $this->createOrder($admin, '40ft');
        [$unit, , $container] = $this->createUsableResources('40ft', '50');

        $driverUser = User::factory()->create([
            'name' => 'Supir Tanpa SIM',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => false,
        ]);
        $driverNoSim = Driver::create([
            'user_id' => $driverUser->id,
            'phone' => '081299990099',
            'license_expires_at' => null,
            'masa_berlaku_sim' => null,
            'status_tugas' => 'standby',
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->withHeader('Idempotency-Key', (string) Str::uuid())
            ->postJson('/api/v1/delivery-order-items/'.$item->id.'/assignments', [
                'unit_id' => $unit->id,
                'driver_id' => $driverNoSim->id,
                'container_id' => $container->id,
                'planned_start_at' => '2026-12-22T02:22:00.000Z',
                'planned_end_at' => '2026-12-23T02:22:00.000Z',
                'expected_do_version' => $order->version,
            ])->assertConflict()
            ->assertJsonPath('code', 'DRIVER_UNAVAILABLE');
    }
}
