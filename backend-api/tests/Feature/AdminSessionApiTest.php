<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminSessionApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_web_session_authenticates_same_origin_api_requests(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.test',
            'password' => 'SecureAdminPassword123!',
            'role' => 'admin',
            'is_active' => true,
        ]);

        $this->withHeaders([
            'Origin' => 'http://127.0.0.1:8000',
            'Referer' => 'http://127.0.0.1:8000/login',
        ])->post('/login', [
            'email' => $admin->email,
            'password' => 'SecureAdminPassword123!',
        ])->assertRedirect('/admin/dashboard');

        $this->assertAuthenticatedAs($admin);
        $this->get('/admin/dashboard')->assertOk();

        $this->withHeaders([
            'Origin' => 'http://127.0.0.1:8000',
            'Referer' => 'http://127.0.0.1:8000/admin/dashboard',
        ])->getJson('/api/v1/me')
            ->assertOk()
            ->assertJsonPath('data.email', $admin->email)
            ->assertJsonPath('data.role', 'admin');
    }
}
