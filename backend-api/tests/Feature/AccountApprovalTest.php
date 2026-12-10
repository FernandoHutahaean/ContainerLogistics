<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AccountApprovalTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_registration_stays_pending_and_cannot_create_super_admin(): void
    {
        $this->post('/register', [
            'name' => 'Admin Baru',
            'email' => 'admin.baru@example.test',
            'no_hp' => '081234567890',
            'role' => 'admin',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])->assertRedirect(route('login'));

        $user = User::where('email', 'admin.baru@example.test')->firstOrFail();
        $this->assertSame('pending', $user->status);
        $this->assertSame('admin', $user->role);
        $this->assertFalse($user->is_active);
        $this->assertTrue(Hash::check('StrongPassword123!', $user->password));

        $this->post('/login', ['email' => $user->email, 'password' => 'StrongPassword123!'])
            ->assertRedirect(route('login'))
            ->assertSessionHas('account_status', 'pending');
        $this->assertGuest();

        $this->from('/register')->post('/register', [
            'name' => 'Tidak Boleh Super Admin',
            'email' => 'forbidden@example.test',
            'no_hp' => '081234567891',
            'role' => 'super_admin',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['email' => 'forbidden@example.test']);
    }

    public function test_driver_registration_cannot_receive_token_before_approval(): void
    {
        $this->postJson('/api/driver/register', [
            'name' => 'Supir Baru',
            'email' => 'supir.baru@example.test',
            'no_hp' => '081234567890',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])->assertCreated()
            ->assertJsonPath('data.role', 'supir')
            ->assertJsonPath('data.status', 'pending');

        $user = User::where('email', 'supir.baru@example.test')->firstOrFail();
        $this->assertFalse($user->driver->is_active);
        $this->postJson('/api/driver/login', [
            'email' => $user->email,
            'password' => 'StrongPassword123!',
            'device_name' => 'test-device',
        ])->assertForbidden()
            ->assertExactJson([
                'status' => 'pending_approval',
                'message' => 'Menunggu Persetujuan Super Admin',
            ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_rejected_accounts_cannot_login_on_web_or_driver_api(): void
    {
        $rejectedAdmin = User::factory()->create([
            'role' => 'admin', 'status' => 'rejected', 'is_active' => false,
        ]);
        $this->post('/login', [
            'email' => $rejectedAdmin->email,
            'password' => 'password',
        ])->assertRedirect(route('login'))->assertSessionHas('account_status', 'rejected');
        $this->assertGuest();

        $rejectedDriver = User::factory()->create([
            'role' => 'supir', 'status' => 'rejected', 'is_active' => false,
        ]);
        $this->postJson('/api/driver/login', [
            'email' => $rejectedDriver->email,
            'password' => 'password',
            'device_name' => 'test-device',
        ])->assertForbidden()->assertExactJson([
            'status' => 'rejected',
            'message' => 'Pendaftaran Anda ditolak. Hubungi Super Admin.',
        ]);
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_driver_bearer_token_does_not_authenticate_web_routes(): void
    {
        $driver = User::factory()->create(['role' => 'supir', 'status' => 'active', 'is_active' => true]);
        $token = $driver->createToken('driver-test', ['driver:jobs'])->plainTextToken;

        $this->withToken($token)->get('/admin/dashboard')->assertRedirect(route('login'));
    }

    public function test_only_super_admin_can_approve_or_reject_pending_accounts(): void
    {
        $pendingAdmin = User::factory()->create(['role' => 'admin', 'status' => 'pending', 'is_active' => false]);
        $pendingMechanic = User::factory()->create(['role' => 'mekanik', 'status' => 'pending', 'is_active' => false]);
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/accounts/'.$pendingAdmin->id.'/approve')->assertForbidden();
        $this->postJson('/api/v1/accounts/'.$pendingMechanic->id.'/reject', ['alasan' => 'Dokumen tidak lengkap'])->assertForbidden();

        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($superAdmin, 'sanctum')
            ->postJson('/api/v1/accounts/'.$pendingAdmin->id.'/approve')
            ->assertOk()->assertJsonPath('data.status', 'active');
        $this->assertDatabaseHas('users', [
            'id' => $pendingAdmin->id,
            'status' => 'active',
            'is_active' => true,
            'approved_by' => $superAdmin->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $pendingAdmin->id,
            'type' => 'account_approved',
        ]);

        $this->postJson('/api/v1/accounts/'.$pendingMechanic->id.'/reject', ['alasan' => 'Dokumen tidak lengkap'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->assertDatabaseHas('users', [
            'id' => $pendingMechanic->id,
            'status' => 'rejected',
            'is_active' => false,
            'approved_by' => $superAdmin->id,
        ]);
    }
}
