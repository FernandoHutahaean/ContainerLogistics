<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ForcedPasswordChangeTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_super_admin_must_change_password_before_using_web(): void
    {
        $user = User::factory()->create([
            'role' => 'super_admin',
            'must_change_password' => true,
            'password' => 'Password123!',
        ]);

        $this->post('/login', ['email' => $user->email, 'password' => 'Password123!'])
            ->assertRedirect(route('password.first-login'));
        $this->get('/admin/dashboard')->assertRedirect(route('password.first-login'));
        $this->get(route('password.first-login'))->assertOk()->assertSee('Ganti kata sandi');

        $this->post(route('password.first-login.update'), [
            'current_password' => 'Password123!',
            'password' => 'NewStrongPassword456!',
            'password_confirmation' => 'NewStrongPassword456!',
        ])->assertRedirect(route('admin.dashboard'));

        $user->refresh();
        $this->assertFalse($user->must_change_password);
        $this->assertTrue(Hash::check('NewStrongPassword456!', $user->password));
        $this->get('/admin/dashboard')->assertOk();
    }

    public function test_api_rejects_accounts_with_forced_password_change(): void
    {
        $user = User::factory()->create(['role' => 'super_admin', 'must_change_password' => true]);
        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')
            ->assertForbidden()->assertJsonPath('status', 'password_change_required');
    }
}
