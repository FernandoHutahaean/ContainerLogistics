<?php

namespace Database\Seeders;

use App\Models\Customer;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    public function run(): void
    {
        $customers = [
            ['CUS-PJL-001', 'PT Samudra Niaga Ekspor', 'Rina Wulandari', '021-5551001', 'ap@samudraniaga.test', 'Jl. Yos Sudarso No. 12, Jakarta Utara', '01.234.567.8-043.000'],
            ['CUS-PJL-002', 'PT Bahari Mandiri Cargo', 'Dedi Kurniawan', '021-5551002', 'finance@baharimandiri.test', 'Kawasan Industri MM2100, Bekasi', '02.345.678.9-017.000'],
            ['CUS-PJL-003', 'PT Tirta Makmur Sejahtera', 'Maya Sari', '022-5551003', 'maya@tirtamakmur.test', 'Jl. Soekarno-Hatta No. 88, Bandung', '03.456.789.0-421.000'],
        ];

        foreach ($customers as [$code, $name, $pic, $phone, $email, $address, $taxNumber]) {
            Customer::query()->firstOrCreate(['code' => $code], [
                'name' => $name,
                'billing_address' => $address,
                'phone' => $phone,
                'email' => $email,
                'tax_number' => $taxNumber,
                'is_active' => true,
                'nama_perusahaan' => $name,
                'pic_name' => $pic,
                'no_telp' => $phone,
                'alamat_penagihan' => $address,
                'npwp' => $taxNumber,
            ]);
        }
    }
}
