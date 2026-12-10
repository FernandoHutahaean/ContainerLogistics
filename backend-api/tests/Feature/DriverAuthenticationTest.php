<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriverAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_approved_driver_can_login_and_read_profile(): void
    {
        $user = User::factory()->create([
            'email' => 'driver@example.test',
            'password' => 'SecureDriverPassword123!',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => true,
        ]);
        Driver::create([
            'user_id' => $user->id,
            'employee_code' => 'DRV-001',
            'phone' => '081234567890',
            'license_number' => 'SIM-TEST-001',
            'license_type' => 'B2',
            'license_expires_at' => now()->addYear()->toDateString(),
            'nomor_sim' => 'SIM-TEST-001',
            'masa_berlaku_sim' => now()->addYear()->toDateString(),
            'is_active' => true,
            'status_tugas' => 'standby',
        ]);

        $login = $this->postJson('/api/driver/login', [
            'email' => 'driver@example.test',
            'password' => 'SecureDriverPassword123!',
            'device_name' => 'integration-test',
        ])->assertOk()->assertJsonPath('data.user.role', 'supir');

        $this->withToken($login->json('data.token'))
            ->getJson('/api/driver/profile')
            ->assertOk()
            ->assertJsonPath('data.driver.id', $user->driver->id)
            ->assertJsonMissingPath('data.driver.license_number');
    }

    public function test_inactive_driver_cannot_login(): void
    {
        $user = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => 'SecureDriverPassword123!',
            'role' => 'supir',
            'status' => 'active',
            'is_active' => false,
        ]);
        Driver::create([
            'user_id' => $user->id,
            'employee_code' => 'DRV-002',
            'phone' => '081234567891',
            'license_number' => 'SIM-TEST-002',
            'license_type' => 'B2',
            'license_expires_at' => now()->addYear()->toDateString(),
            'is_active' => true,
        ]);

        $this->postJson('/api/driver/login', [
            'email' => 'inactive@example.test',
            'password' => 'SecureDriverPassword123!',
            'device_name' => 'integration-test',
        ])->assertForbidden()->assertJsonPath('status', 'error');
    }

    public function test_staff_cannot_access_driver_api_and_driver_api_requires_authentication(): void
    {
        $staff = User::factory()->create(['role' => 'admin', 'status' => 'active']);
        $this->actingAs($staff, 'sanctum')->getJson('/api/driver/orders')->assertForbidden();
        auth()->guard('sanctum')->forgetUser();
        $this->getJson('/api/driver/orders')->assertUnauthorized();
    }
}