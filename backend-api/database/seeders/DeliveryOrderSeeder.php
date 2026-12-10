<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DoPhoto;
use App\Models\Driver;
use App\Models\GpsLog;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

class DeliveryOrderSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@pjl.test')->firstOrFail();
        $rows = [
            ['DO-2026-0001', 'CUS-PJL-001', 'budi@pjl.test', 'PJL-01', 'CONT001234', '40ft', 'SEG778801', 'NPE-2026-0457', 'Depo Cakung', 'Pelabuhan Tanjung Priok JICT', now()->subDays(2), '2750000.00', 'completed', 'selesai'],
            ['DO-2026-0002', 'CUS-PJL-002', 'slamet@pjl.test', 'PJL-02', 'CONT005678', '20ft', 'SEG778802', null, 'Depo Cikarang', 'MM2100 Bekasi', now()->subDay(), '1850000.00', 'completed', 'selesai'],
            ['DO-2026-0003', 'CUS-PJL-003', 'budi@pjl.test', 'PJL-01', null, '40ft', null, null, 'Depo Marunda', 'Bandung', now(), '5200000.00', 'confirmed', 'siap_berangkat'],
        ];

        foreach ($rows as [$number, $customerCode, $driverEmail, $unitCode, $containerNumber, $size, $seal, $npe, $origin, $destination, $date, $tariff, $status, $mobileStatus]) {
            $customer = Customer::query()->where('code', $customerCode)->firstOrFail();
            $driver = Driver::query()->whereHas('user', fn ($query) => $query->where('email', $driverEmail))->firstOrFail();
            $unit = Unit::query()->where('code', $unitCode)->firstOrFail();
            $start = $status === 'completed' ? $date->copy()->setTime(7, 0) : now()->addDay()->setTime(7, 0);
            $order = DeliveryOrder::query()->firstOrCreate(['number' => $number], [
                'customer_id' => $customer->id,
                'order_date' => $date->toDateString(),
                'origin_name' => $origin,
                'origin_address' => $origin,
                'destination_name' => $destination,
                'destination_address' => $destination,
                'planned_start_at' => $start,
                'planned_end_at' => $start->copy()->addHours(6),
                'status' => $status,
                'created_by' => $admin->id,
                'nomor_do' => $number,
                'driver_id' => $driver->id,
                'unit_id' => $unit->id,
                'nomor_kontainer' => $containerNumber,
                'ukuran_kontainer' => $size,
                'nomor_segel' => $seal,
                'nomor_npe' => $npe,
                'catatan_muatan' => 'Pengiriman kontainer sesuai dokumen customer.',
                'lokasi_depo_asal' => $origin,
                'lokasi_tujuan' => $destination,
                'tanggal_muat' => $date->toDateString(),
                'tarif_pengiriman' => $tariff,
                'status_mobile' => $mobileStatus,
                'waktu_mulai_gps' => $status === 'completed' ? $start : null,
                'waktu_selesai' => $status === 'completed' ? $start->copy()->addHours(6) : null,
            ]);

            if (! $order->items()->exists()) {
                $order->items()->create([
                    'cargo_type' => 'Kontainer ekspor',
                    'container_size' => $size,
                    'quantity' => 1,
                    'unit_price' => $tariff,
                ]);
            }

            if ($status === 'completed' && ! $order->gpsLogs()->exists()) {
                foreach ([[-6.1421, 106.9534], [-6.1183, 106.8872]] as $index => [$latitude, $longitude]) {
                    GpsLog::create([
                        'delivery_order_id' => $order->id,
                        'unit_id' => $unit->id,
                        'latitude' => $latitude,
                        'longitude' => $longitude,
                        'speed' => 28 + $index * 6,
                        'recorded_at' => $start->copy()->addHours($index * 3),
                    ]);
                }
            }

            if ($status === 'completed') {
                $photoStages = [
                    ['ambil_depo', -6.1421, 106.9534],
                    ['tiba_tujuan', -6.1183, 106.8872],
                    ['kembali_depo', -6.1421, 106.9534],
                ];

                foreach ($photoStages as $index => [$stage, $latitude, $longitude]) {
                    $samplePath = 'do-photos/'.$order->id.'/sample-'.$stage.'.jpg';
                    $photo = DoPhoto::query()->firstOrCreate(
                        ['delivery_order_id' => $order->id, 'tahap_foto' => $stage],
                        [
                            'file_path' => $samplePath,
                            'latitude' => $latitude,
                            'longitude' => $longitude,
                            'uploaded_at' => $start->copy()->addHours($index * 2),
                            'verified_by' => $admin->id,
                            'verified_at' => $start->copy()->addHours(6)->addMinutes($index),
                            'status_verifikasi' => 'terverifikasi',
                        ],
                    );

                    if ($photo->file_path === $samplePath && ! Storage::disk('public')->exists($samplePath)) {
                        Storage::disk('public')->put($samplePath, $this->demoProofPhoto($stage));
                    }
                }
            }
        }
    }

    private function demoProofPhoto(string $stage): string
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw new \RuntimeException('Ekstensi GD diperlukan untuk membuat foto demo.');
        }

        $image = imagecreatetruecolor(960, 540);
        $background = imagecolorallocate($image, 239, 246, 255);
        $navy = imagecolorallocate($image, 11, 31, 58);
        $blue = imagecolorallocate($image, 37, 99, 235);
        imagefill($image, 0, 0, $background);
        imagefilledrectangle($image, 0, 0, 960, 18, $blue);
        imagestring($image, 5, 40, 80, 'DEMO ONLY - NOT OPERATIONAL PROOF', $navy);
        imagestring($image, 5, 40, 130, 'PHOTO STAGE: '.strtoupper($stage), $navy);

        ob_start();
        imagejpeg($image, null, 88);
        $contents = (string) ob_get_clean();
        imagedestroy($image);

        return $contents;
    }
}
