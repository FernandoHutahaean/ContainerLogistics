<?php

namespace Tests\Feature;

use App\Models\Container;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class PurgeDemoDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_force_removes_only_master_rows_with_demo_identifiers(): void
    {
        Storage::fake('local');
        $demo = $this->customer('CUS-DEMO-001');
        $real = $this->customer('CUS-PJ-001');

        $exitCode = Artisan::call('demo:purge', ['--force' => true]);

        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertDatabaseMissing('customers', ['id' => $demo->id]);
        $this->assertDatabaseHas('customers', ['id' => $real->id, 'code' => 'CUS-PJ-001']);
    }

    public function test_demo_unit_used_by_a_real_trip_blocks_force_without_deleting_anything(): void
    {
        Storage::fake('local');
        $fixture = $this->trip('TRP-REAL-UNIT', 'TRK-DEMO-001');

        $exitCode = Artisan::call('demo:purge', ['--force' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('trips.unit_id', Artisan::output());
        $this->assertDatabaseHas('units', ['id' => $fixture['unit']->id, 'code' => 'TRK-DEMO-001']);
        $this->assertDatabaseHas('trips', ['id' => $fixture['trip']->id, 'number' => 'TRP-REAL-UNIT']);
    }

    public function test_demo_trip_identifier_attached_to_real_order_blocks_force(): void
    {
        Storage::fake('local');
        $fixture = $this->trip('TRIP-DEMO-ATTACHED-REAL-ORDER', 'TRK-PJ-001');

        $exitCode = Artisan::call('demo:purge', ['--force' => true]);

        $this->assertSame(1, $exitCode);
        $this->assertStringContainsString('trips.delivery_order_id', Artisan::output());
        $this->assertDatabaseHas('delivery_orders', ['id' => $fixture['order']->id, 'number' => $fixture['order']->number]);
        $this->assertDatabaseHas('trips', ['id' => $fixture['trip']->id, 'number' => 'TRIP-DEMO-ATTACHED-REAL-ORDER']);
    }

    private function customer(string $code): Customer
    {
        return Customer::create([
            'code' => $code,
            'name' => 'Customer '.$code,
            'billing_address' => 'Alamat pengujian',
            'phone' => '02112345678',
            'is_active' => true,
        ]);
    }

    private function trip(string $tripNumber, string $unitCode): array
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $driverUser = User::factory()->create(['role' => 'supir', 'is_active' => true]);
        $customer = $this->customer('CUS-PJ-'.Str::upper(Str::random(8)));
        $driver = Driver::create([
            'user_id' => $driverUser->id,
            'employee_code' => 'DRV-'.Str::upper(Str::random(8)),
            'phone' => '081234567890',
            'license_number' => 'SIM-'.Str::upper(Str::random(8)),
            'license_type' => 'B2',
            'license_expires_at' => now()->addYears(2)->toDateString(),
            'is_active' => true,
        ]);
        $order = DeliveryOrder::create([
            'customer_id' => $customer->id,
            'number' => 'DO-PJ-'.Str::upper(Str::random(8)),
            'order_date' => now()->toDateString(),
            'origin_name' => 'Depo Jakarta', 'origin_address' => 'Jakarta',
            'destination_name' => 'Gudang Surabaya', 'destination_address' => 'Surabaya',
            'planned_start_at' => now()->addDays(2), 'planned_end_at' => now()->addDays(3),
            'status' => 'confirmed', 'created_by' => $admin->id,
        ]);
        $item = DeliveryOrderItem::create([
            'delivery_order_id' => $order->id, 'cargo_type' => 'Barang umum',
            'container_size' => '40ft', 'quantity' => 1, 'unit_price' => '1000000.00',
        ]);
        $unit = Unit::create([
            'code' => $unitCode, 'license_plate' => 'B '.random_int(1000, 9999).' XYZ',
            'supported_container_size' => '40ft', 'administrative_status' => 'active',
            'odometer_km' => 10000, 'inspection_valid_until' => now()->addYear()->toDateString(),
            'registration_valid_until' => now()->addYear()->toDateString(),
        ]);
        $container = Container::create([
            'number' => 'CONT-'.Str::upper(Str::random(8)), 'size' => '40ft',
            'condition_status' => 'good', 'is_active' => true,
        ]);
        $trip = Trip::create([
            'delivery_order_item_id' => $item->id, 'number' => $tripNumber,
            'unit_id' => $unit->id, 'driver_id' => $driver->id, 'container_id' => $container->id,
            'planned_start_at' => now()->addDays(2), 'planned_end_at' => now()->addDays(2)->addHours(5),
            'status' => 'assigned', 'created_by' => $admin->id,
        ]);

        return compact('order', 'unit', 'trip');
    }
}
