<?php

namespace App\Services;

use App\Models\Maintenance;
use App\Models\Unit;
use App\Models\User;
use App\Support\ApiException;
use App\Support\Audit;
use App\Support\DocumentNumber;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class MaintenanceService
{
    public function __construct(private DocumentNumber $numbers, private Audit $audit) {}

    public function schedule(User $actor, array $input): Maintenance
    {
        return DB::transaction(function () use ($actor, $input) {
            $unit = Unit::whereKey($input['unit_id'])->lockForUpdate()->firstOrFail();
            if ($unit->status === 'dalam_perjalanan') {
                throw new ApiException('Servis tidak dapat dimulai saat unit dalam perjalanan.', 'UNIT_IN_TRANSIT', 409);
            }
            if ($unit->status === 'terkunci_servis') {
                throw new ApiException('Unit sudah terkunci untuk servis aktif.', 'UNIT_SERVICE_LOCKED', 409);
            }
            if ($unit->administrative_status === 'retired') {
                throw new ApiException('Truk pensiun tidak dapat dijadwalkan untuk maintenance.', 'UNIT_RETIRED');
            }
            $start = CarbonImmutable::parse($input['scheduled_start_at'])->utc();
            $end = CarbonImmutable::parse($input['scheduled_end_at'])->utc();
            $bufferedStart = $start->subMinutes(config('company.assignment_buffer_minutes'));
            $bufferedEnd = $end->addMinutes(config('company.assignment_buffer_minutes'));
            $tripConflict = $unit->trips()->whereNotIn('status', ['cancelled', 'completed', 'failed'])
                ->where('planned_start_at', '<', $bufferedEnd)->where('planned_end_at', '>', $bufferedStart)->exists();
            $maintenanceConflict = Maintenance::where('unit_id', $unit->id)->whereIn('status', ['scheduled', 'in_progress'])
                ->where('scheduled_start_at', '<', $bufferedEnd)->where('scheduled_end_at', '>', $bufferedStart)->exists();
            if ($tripConflict || $maintenanceConflict) {
                throw new ApiException('Jadwal maintenance berbenturan dengan perjalanan atau maintenance lain.', 'MAINTENANCE_SCHEDULE_CONFLICT');
            }
            $serviceNumber = $this->numbers->next('SRV');
            $record = Maintenance::create([
                'unit_id' => $unit->id,
                'number' => $serviceNumber,
                'kode_servis' => $serviceNumber,
                'type' => $input['type'],
                'scheduled_start_at' => $start,
                'scheduled_end_at' => $end,
                'complaint' => $input['complaint'],
                'estimated_cost' => $input['estimated_cost'] ?? '0.00',
                'status' => 'scheduled',
                'status_mobile' => 'sedang_servis',
                'tanggal_masuk' => $start->toDateString(),
                'mekanik_id' => $actor->id,
                'created_by' => $actor->id,
            ]);
            $unit->update(['status' => 'terkunci_servis']);
            $this->audit->record($actor, 'maintenance.scheduled', 'maintenance', $record->id, ['number' => $record->number, 'unit_id' => $unit->id]);
            return $record;
        }, 3);
    }

    public function updateSchedule(User $actor, int $id, array $input): Maintenance
    {
        return DB::transaction(function () use ($actor, $id, $input) {
            $reference = Maintenance::query()->findOrFail($id);
            $unit = Unit::query()->whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $record = Maintenance::query()->whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $input['version']) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'scheduled') throw new ApiException('Hanya jadwal maintenance yang dapat diubah.', 'MAINTENANCE_NOT_EDITABLE');

            $start = CarbonImmutable::parse($input['scheduled_start_at'] ?? $record->scheduled_start_at)->utc();
            $end = CarbonImmutable::parse($input['scheduled_end_at'] ?? $record->scheduled_end_at)->utc();
            if (! $end->greaterThan($start)) throw new ApiException('Waktu selesai harus setelah waktu mulai.', 'INVALID_MAINTENANCE_TIME', 422);
            $bufferedStart = $start->subMinutes(config('company.assignment_buffer_minutes', 60));
            $bufferedEnd = $end->addMinutes(config('company.assignment_buffer_minutes', 60));
            $tripConflict = $unit->trips()->whereNotIn('status', ['cancelled', 'completed', 'failed'])
                ->where('planned_start_at', '<', $bufferedEnd)->where('planned_end_at', '>', $bufferedStart)->exists();
            $maintenanceConflict = Maintenance::query()->where('unit_id', $unit->id)->whereKeyNot($record->id)
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->where('scheduled_start_at', '<', $bufferedEnd)->where('scheduled_end_at', '>', $bufferedStart)->exists();
            if ($tripConflict || $maintenanceConflict) {
                throw new ApiException('Jadwal maintenance berbenturan dengan perjalanan atau maintenance lain.', 'MAINTENANCE_SCHEDULE_CONFLICT');
            }

            $before = ['scheduled_start_at' => $record->scheduled_start_at->toISOString(), 'scheduled_end_at' => $record->scheduled_end_at->toISOString()];
            $record->fill(collect($input)->except('version')->all());
            $record->scheduled_start_at = $start;
            $record->scheduled_end_at = $end;
            $record->version++;
            $record->save();
            $this->audit->record($actor, 'maintenance.schedule_updated', 'maintenance', $record->id, [
                'scheduled_start_at' => $start->toISOString(), 'scheduled_end_at' => $end->toISOString(),
            ], $before);

            return $record->fresh(['unit', 'items']);
        }, 3);
    }

    public function start(User $actor, int $id, int $version, int $odometer): Maintenance
    {
        return DB::transaction(function () use ($actor, $id, $version, $odometer) {
            $reference = Maintenance::findOrFail($id);
            $unit = Unit::whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $record = Maintenance::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $version) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'scheduled') throw new ApiException('Hanya maintenance terjadwal dapat dimulai.', 'MAINTENANCE_NOT_STARTABLE');
            if ($odometer < $unit->odometer_km) throw new ApiException('Odometer tidak boleh lebih rendah dari pembacaan sebelumnya.', 'ODOMETER_CANNOT_DECREASE', 422);
            $record->update(['status' => 'in_progress', 'status_mobile' => 'sedang_servis', 'actual_start_at' => now(), 'odometer_km' => $odometer, 'version' => $record->version + 1]);
            $unit->update(['status' => 'terkunci_servis']);
            $unit->update(['odometer_km' => $odometer]);
            $this->audit->record($actor, 'maintenance.started', 'maintenance', $record->id, ['status' => 'in_progress', 'odometer_km' => $odometer]);
            return $record;
        }, 3);
    }

    public function replaceItems(User $actor, int $id, int $version, array $items): Maintenance
    {
        return DB::transaction(function () use ($actor, $id, $version, $items) {
            $record = Maintenance::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $version) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'in_progress') throw new ApiException('Rincian pekerjaan hanya dapat diubah saat maintenance berlangsung.', 'MAINTENANCE_ITEMS_LOCKED');
            $record->items()->delete();
            $record->items()->createMany($items);
            $record->details()->delete();
            foreach ($items as $item) {
                if (filled($item['spare_part_name'] ?? null)) {
                    $quantity = (int) ($item['quantity'] ?? 1);
                    $unitPrice = (string) ($item['parts_unit_price'] ?? '0.00');
                    $record->details()->create(['kategori' => 'sparepart', 'nama_item' => $item['spare_part_name'], 'qty' => $quantity, 'harga_satuan' => $unitPrice, 'subtotal' => (string) BigDecimal::of($quantity)->multipliedBy($unitPrice)]);
                }
                if (filled($item['work_description'] ?? null)) {
                    $labor = (string) ($item['labor_cost'] ?? '0.00');
                    $record->details()->create(['kategori' => 'jasa', 'nama_item' => $item['work_description'], 'qty' => 1, 'harga_satuan' => $labor, 'subtotal' => $labor]);
                }
            }
            $record->increment('version');
            $this->audit->record($actor, 'maintenance.items_updated', 'maintenance', $record->id, ['item_count' => count($items)]);
            return $record->fresh('items');
        }, 3);
    }

    public function complete(User $actor, int $id, array $input): Maintenance
    {
        return DB::transaction(function () use ($actor, $id, $input) {
            $reference = Maintenance::findOrFail($id);
            $unit = Unit::whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $record = Maintenance::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $input['version']) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'in_progress' || ! $record->actual_start_at) throw new ApiException('Maintenance belum dimulai.', 'MAINTENANCE_NOT_IN_PROGRESS');
            if (! $input['release_check_passed']) throw new ApiException('Pemeriksaan pelepasan wajib lulus.', 'RELEASE_CHECK_REQUIRED', 422);
            if (! $record->items()->exists()) throw new ApiException('Tambahkan rincian pekerjaan sebelum menyelesaikan maintenance.', 'MAINTENANCE_ITEMS_REQUIRED', 422);
            $actualEnd = CarbonImmutable::parse($input['actual_end_at'] ?? now())->utc();
            if ($actualEnd->lessThan(CarbonImmutable::parse($record->actual_start_at))) throw new ApiException('Waktu selesai tidak boleh sebelum maintenance dimulai.', 'INVALID_MAINTENANCE_TIME', 422);
            $total = BigDecimal::zero();
            foreach ($record->items as $item) {
                $parts = BigDecimal::of($item->quantity)->multipliedBy($item->parts_unit_price);
                $total = $total->plus($parts)->plus($item->labor_cost);
            }
            $actualCost = $total->toScale(2, RoundingMode::HALF_UP)->__toString();
            $record->update([
                'status' => 'completed', 'status_mobile' => 'selesai', 'actual_end_at' => $actualEnd, 'actual_cost' => $actualCost, 'tanggal_selesai' => $actualEnd->toDateString(), 'total_biaya' => $actualCost,
                'release_check_passed' => true, 'version' => $record->version + 1,
                'next_due_date' => $input['next_due_date'] ?? null,
                'next_due_odometer_km' => $input['next_due_odometer_km'] ?? null,
            ]);
            if (isset($input['odometer_km']) && $input['odometer_km'] < $unit->odometer_km) {
                throw new ApiException('Odometer tidak boleh turun.', 'ODOMETER_CANNOT_DECREASE', 422);
            }
            if (isset($input['odometer_km'])) {
                $record->update(['odometer_km' => $input['odometer_km']]);
                $unit->update(['odometer_km' => $input['odometer_km']]);
            }
            $otherActive = Maintenance::query()->where('unit_id', $unit->id)->whereKeyNot($record->id)->whereIn('status_mobile', ['sedang_servis'])->exists();
            if (! $otherActive) {
                $unit->update(['status' => 'tersedia']);
            }
            $this->audit->record($actor, 'maintenance.completed', 'maintenance', $record->id, ['actual_cost' => $actualCost, 'release_check_passed' => true]);
            return $record->fresh(['unit', 'items']);
        }, 3);
    }

    public function cancel(User $actor, int $id, int $version, string $reason): Maintenance
    {
        return DB::transaction(function () use ($actor, $id, $version, $reason) {
            $reference = Maintenance::findOrFail($id);
            Unit::whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $record = Maintenance::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $version) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'scheduled') throw new ApiException('Hanya maintenance terjadwal dapat dibatalkan.', 'MAINTENANCE_NOT_CANCELLABLE');
            $record->update(['status' => 'cancelled', 'version' => $record->version + 1]);
            $this->audit->record($actor, 'maintenance.cancelled', 'maintenance', $record->id, ['status' => 'cancelled'], null, $reason);
            return $record;
        }, 3);
    }
}
