<?php

namespace Database\Seeders;

use App\Models\Unit;
use Illuminate\Database\Seeder;

class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $units = [
            ['PJL-01', 'B 9123 PJL', 'Hino', 'Head Truck Trailer', 2020, '40ft'],
            ['PJL-02', 'B 9124 PJL', 'Hino', 'Truk Kontainer 20ft', 2021, '20ft'],
            ['PJL-03', 'B 9125 PJL', 'Isuzu', 'Head Truck Trailer', 2019, '40ft'],
            ['PJL-04', 'B 9126 PJL', 'Mitsubishi Fuso', 'Head Truck Trailer', 2018, '40ft'],
            ['PJL-05', 'B 9127 PJL', 'Hino', 'Truk Kontainer 20ft', 2022, '20ft'],
        ];

        foreach ($units as [$code, $plate, $brand, $type, $year, $size]) {
            Unit::query()->firstOrCreate(['code' => $code], [
                'license_plate' => $plate,
                'supported_container_size' => $size,
                'administrative_status' => 'active',
                'odometer_km' => 100000,
                'inspection_valid_until' => now()->addMonths(6)->toDateString(),
                'registration_valid_until' => now()->addMonths(12)->toDateString(),
                'kode_unit' => $code,
                'nomor_polisi' => $plate,
                'merk' => $brand,
                'jenis_kendaraan' => $type,
                'tahun' => $year,
                'status' => 'tersedia',
            ]);
        }
    }
}
