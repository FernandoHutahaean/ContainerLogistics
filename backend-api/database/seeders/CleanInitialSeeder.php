<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class CleanInitialSeeder extends Seeder
{
    public function run(): void
    {
        $superAdmin = User::query()->firstOrCreate(['email' => 'superadmin@pjl.local'], [
            'name' => 'Super Admin PJL',
            'password' => 'password123',
            'role' => 'super_admin',
            'status' => 'active',
            'is_active' => true,
            'must_change_password' => true,
            'no_hp' => null,
            'approved_by' => null,
            'approved_at' => null,
            'rejection_reason' => null,
        ]);

        foreach ([
            ['name' => 'Admin Operasional', 'email' => 'admin@pjl.local', 'role' => 'admin'],
            ['name' => 'Mekanik Bengkel', 'email' => 'mekanik@pjl.local', 'role' => 'mekanik'],
        ] as $account) {
            User::query()->firstOrCreate(['email' => $account['email']], [
                ...$account,
                'password' => 'password123',
                'status' => 'active',
                'is_active' => true,
                'must_change_password' => true,
                'no_hp' => null,
                'approved_by' => $superAdmin->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);
        }
    }
}
