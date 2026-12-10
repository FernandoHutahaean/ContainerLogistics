<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\User;
use Illuminate\Database\Seeder;

class DriverSeeder extends Seeder
{
    public function run(): void
    {
        $drivers = [
            ['email' => 'budi@pjl.test', 'code' => 'DRV-PJL-001', 'phone' => '081200000001', 'sim' => 'SIM-B2-110245', 'expires' => '2028-05-20', 'address' => 'Jl. Raya Narogong, Bekasi', 'active' => true],
            ['email' => 'slamet@pjl.test', 'code' => 'DRV-PJL-002', 'phone' => '081200000002', 'sim' => 'SIM-B2-110388', 'expires' => '2027-09-14', 'address' => 'Jl. Cakung Cilincing, Jakarta Utara', 'active' => true],
            ['email' => 'agus@pjl.test', 'code' => 'DRV-PJL-003', 'phone' => '081200000003', 'sim' => 'SIM-B2-110501', 'expires' => '2026-12-30', 'address' => 'Jl. Kali Baru, Jakarta Utara', 'active' => false],
        ];

        foreach ($drivers as $data) {
            $user = User::query()->where('email', $data['email'])->firstOrFail();
            Driver::query()->firstOrCreate(['user_id' => $user->id], [
                'employee_code' => $data['code'],
                'phone' => $data['phone'],
                'license_number' => $data['sim'],
                'license_type' => 'B2 Umum',
                'license_expires_at' => $data['expires'],
                'nomor_sim' => $data['sim'],
                'masa_berlaku_sim' => $data['expires'],
                'alamat' => $data['address'],
                'foto_profil' => null,
                'status_tugas' => $data['active'] ? 'standby' : 'nonaktif',
                'is_active' => $data['active'],
            ]);
        }
    }
}
