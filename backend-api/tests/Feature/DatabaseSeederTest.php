<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\DeliveryOrder;
use App\Models\DoPhoto;
use App\Models\Invoice;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class DatabaseSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_clean_initial_seeder_creates_only_three_staff_accounts(): void
    {
        $this->seed();
        $this->seed();

        $this->assertDatabaseCount('users', 3);
        $this->assertDatabaseHas('users', [
            'email' => 'superadmin@pjl.local', 'role' => 'super_admin', 'status' => 'active', 'is_active' => true,
            'must_change_password' => true,
        ]);

        foreach ([
            'admin@pjl.local' => 'admin',
            'mekanik@pjl.local' => 'mekanik',
        ] as $email => $role) {
            $this->assertDatabaseHas('users', [
                'email' => $email, 'role' => $role, 'status' => 'active', 'is_active' => true,
                'must_change_password' => true,
            ]);
        }

        foreach (User::query()->get() as $user) {
            $this->assertTrue(Hash::check('password123', $user->password));
        }

        $this->assertSame([
            'drivers' => 0,
            'units' => 0,
            'customers' => 0,
            'containers' => 0,
            'delivery_orders' => 0,
            'delivery_order_items' => 0,
            'trips' => 0,
            'trip_locations' => 0,
            'trip_proofs' => 0,
            'do_photos' => 0,
            'gps_logs' => 0,
            'maintenances' => 0,
            'maintenance_details' => 0,
            'maintenance_items' => 0,
            'invoices' => 0,
            'invoice_items' => 0,
            'notifications' => 0,
            'personal_access_tokens' => 0,
            'sessions' => 0,
        ], [
            'drivers' => Driver::count(),
            'units' => \App\Models\Unit::count(),
            'customers' => \App\Models\Customer::count(),
            'containers' => \App\Models\Container::count(),
            'delivery_orders' => DeliveryOrder::count(),
            'delivery_order_items' => \App\Models\DeliveryOrderItem::count(),
            'trips' => Trip::count(),
            'trip_locations' => \App\Models\TripLocation::count(),
            'trip_proofs' => \App\Models\TripProof::count(),
            'do_photos' => DoPhoto::count(),
            'gps_logs' => \App\Models\GpsLog::count(),
            'maintenances' => Maintenance::count(),
            'maintenance_details' => \App\Models\MaintenanceDetail::count(),
            'maintenance_items' => \App\Models\MaintenanceItem::count(),
            'invoices' => Invoice::count(),
            'invoice_items' => \App\Models\InvoiceItem::count(),
            'notifications' => DB::table('notifications')->count(),
            'personal_access_tokens' => \Laravel\Sanctum\PersonalAccessToken::count(),
            'sessions' => \Illuminate\Support\Facades\DB::table('sessions')->count(),
        ]);
    }
}
