<?php

namespace Database\Seeders;

use App\Models\Maintenance;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;

class MaintenanceSeeder extends Seeder
{
    public function run(): void
    {
        $mechanic = User::query()->where('email', 'mekanik@pjl.test')->firstOrFail();
        $activeUnit = Unit::query()->where('code', 'PJL-04')->firstOrFail();
        $activeStart = now()->startOfDay()->setTime(8, 0);
        $active = Maintenance::query()->firstOrCreate(['number' => 'SRV-'.now()->format('Y').'-0001'], [
            'unit_id' => $activeUnit->id,
            'type' => 'corrective',
            'scheduled_start_at' => $activeStart,
            'scheduled_end_at' => $activeStart->copy()->addHours(10),
            'actual_start_at' => $activeStart,
            'complaint' => 'Rem blong sebelah kiri dan oli rembes.',
            'status' => 'in_progress',
            'estimated_cost' => '2460000.00',
            'actual_cost' => '0.00',
            'version' => 1,
            'created_by' => $mechanic->id,
            'kode_servis' => 'SRV-'.now()->format('Y').'-0001',
            'mekanik_id' => $mechanic->id,
            'tanggal_masuk' => now()->toDateString(),
            'keluhan_kerusakan' => 'Rem blong sebelah kiri dan oli rembes.',
            'total_biaya' => '2460000.00',
            'status_mobile' => 'sedang_servis',
        ]);
        $this->ensureDetails($active, [
            ['work_description' => 'Ganti kampas rem', 'spare_part_name' => 'Kampas Rem Set', 'quantity' => 2, 'parts_unit_price' => '450000.00', 'labor_cost' => '0.00'],
            ['work_description' => 'Ganti oli mesin', 'spare_part_name' => 'Oli Mesin 15W-40', 'quantity' => 3, 'parts_unit_price' => '320000.00', 'labor_cost' => '0.00'],
            ['work_description' => 'Servis rem dan kaki-kaki', 'spare_part_name' => null, 'quantity' => 1, 'parts_unit_price' => '0.00', 'labor_cost' => '600000.00'],
        ]);
        if (in_array($active->status, ['scheduled', 'in_progress'], true)) {
            $activeUnit->update(['status' => 'terkunci_servis']);
        }

        $completedUnit = Unit::query()->where('code', 'PJL-03')->firstOrFail();
        $completedStart = now()->subDays(16)->setTime(8, 0);
        $completed = Maintenance::query()->firstOrCreate(['number' => 'SRV-'.now()->format('Y').'-0002'], [
            'unit_id' => $completedUnit->id,
            'type' => 'corrective',
            'scheduled_start_at' => $completedStart,
            'scheduled_end_at' => $completedStart->copy()->addHours(4),
            'actual_start_at' => $completedStart,
            'actual_end_at' => $completedStart->copy()->addHours(4),
            'complaint' => 'Ganti ban belakang.',
            'status' => 'completed',
            'estimated_cost' => '320000.00',
            'actual_cost' => '320000.00',
            'release_check_passed' => true,
            'version' => 2,
            'created_by' => $mechanic->id,
            'kode_servis' => 'SRV-'.now()->format('Y').'-0002',
            'mekanik_id' => $mechanic->id,
            'tanggal_masuk' => $completedStart->toDateString(),
            'tanggal_selesai' => $completedStart->copy()->addHours(4)->toDateString(),
            'keluhan_kerusakan' => 'Ganti ban belakang.',
            'total_biaya' => '320000.00',
            'status_mobile' => 'selesai',
        ]);
        $this->ensureDetails($completed, [
            ['work_description' => 'Ganti ban belakang', 'spare_part_name' => 'Ban truk belakang', 'quantity' => 1, 'parts_unit_price' => '320000.00', 'labor_cost' => '0.00'],
        ]);
    }

    private function ensureDetails(Maintenance $maintenance, array $items): void
    {
        if (! $maintenance->items()->exists()) {
            $maintenance->items()->createMany($items);
        }
        if ($maintenance->details()->exists()) {
            return;
        }

        foreach ($items as $item) {
            if ($item['spare_part_name']) {
                $maintenance->details()->create([
                    'kategori' => 'sparepart',
                    'nama_item' => $item['spare_part_name'],
                    'qty' => $item['quantity'],
                    'harga_satuan' => $item['parts_unit_price'],
                    'subtotal' => (string) ((int) $item['quantity'] * (float) $item['parts_unit_price']),
                ]);
            }
            if ((float) $item['labor_cost'] > 0) {
                $maintenance->details()->create([
                    'kategori' => 'jasa',
                    'nama_item' => $item['work_description'],
                    'qty' => 1,
                    'harga_satuan' => $item['labor_cost'],
                    'subtotal' => $item['labor_cost'],
                ]);
            }
        }
    }
}
