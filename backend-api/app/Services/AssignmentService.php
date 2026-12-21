<?php

namespace App\Services;

use App\Models\Container;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use App\Support\ApiException;
use App\Support\Audit;
use App\Support\DocumentNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AssignmentService
{
    public function __construct(private DocumentNumber $numbers, private Audit $audit) {}

    public function assign(User $actor, int $itemId, array $input): Trip
    {
        return DB::transaction(function () use ($actor, $itemId, $input) {
            $itemReference = DeliveryOrderItem::query()->findOrFail($itemId);
            $order = DeliveryOrder::query()->whereKey($itemReference->delivery_order_id)->lockForUpdate()->firstOrFail();
            $item = DeliveryOrderItem::query()->whereKey($itemId)->lockForUpdate()->firstOrFail();

            if ((int) $input['expected_do_version'] !== (int) $order->version) {
                throw new ApiException('Delivery Order berubah. Muat ulang sebelum menugaskan.', 'STALE_VERSION');
            }
            if (! in_array($order->status, ['confirmed', 'in_progress'], true)) {
                throw new ApiException('Hanya DO terkonfirmasi yang dapat ditugaskan.', 'DO_NOT_ASSIGNABLE');
            }
            if (Trip::where('delivery_order_item_id', $item->id)->whereNotIn('status', ['cancelled', 'failed'])->count() >= $item->quantity) {
                throw new ApiException('Seluruh kuantitas detail DO sudah ditugaskan.', 'DO_QUANTITY_EXHAUSTED');
            }

            $unit = Unit::query()->whereKey($input['unit_id'])->lockForUpdate()->firstOrFail();
            $driver = Driver::query()->whereKey($input['driver_id'])->lockForUpdate()->firstOrFail();
            $container = Container::query()->whereKey($input['container_id'])->lockForUpdate()->firstOrFail();
            $start = CarbonImmutable::parse($input['planned_start_at'])->utc();
            $end = CarbonImmutable::parse($input['planned_end_at'])->utc();

            $this->assertResourcesUsable($unit, $driver, $container, $item, $end);
            $this->assertNoConflict($unit->id, $driver->id, $container->id, $start, $end);

            $trip = Trip::create([
                'delivery_order_item_id' => $item->id,
                'number' => $this->numbers->next('TRP'),
                'no_surat_jalan_pjl' => $this->numbers->next('SJ-PJL'),
                'status_sj_pjl' => 'terbit_ke_supir',
                'unit_id' => $unit->id,
                'driver_id' => $driver->id,
                'container_id' => $container->id,
                'planned_start_at' => $start,
                'planned_end_at' => $end,
                'status' => 'assigned',
                'created_by' => $actor->id,
            ]);

            $order->update(['driver_id' => $driver->id, 'unit_id' => $unit->id, 'status_mobile' => 'siap_berangkat', 'version' => $order->version + 1]);
            $trip->histories()->create([
                'from_status' => null,
                'to_status' => 'assigned',
                'actor_id' => $actor->id,
                'occurred_at' => now(),
                'client_event_id' => (string) Str::uuid(),
            ]);
            $driver->user?->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'do_assigned',
                'data' => [
                    'title' => 'Tugas pengiriman baru',
                    'message' => 'Anda mendapat tugas '.$order->number.'.',
                    'delivery_order_id' => $order->id,
                    'nomor_do' => $order->number,
                    'delivery_order_number' => $order->number,
                ],
            ]);
            $this->audit->record($actor, 'trip.assigned', 'trip', $trip->id, [
                'number' => $trip->number, 'unit_id' => $unit->id, 'driver_id' => $driver->id, 'container_id' => $container->id,
            ]);

            return $trip->fresh();
        }, 3);
    }

    public function assertResourcesUsable(Unit $unit, Driver $driver, Container $container, DeliveryOrderItem $item, CarbonImmutable $end): void
    {
        $unit->loadMissing([]);
        $driver->loadMissing('user');
        if ($unit->status === 'terkunci_servis') {
            throw new ApiException('Unit sedang dalam servis bengkel.', 'UNIT_SERVICE_LOCKED', 409);
        }
        if ($unit->status !== 'tersedia') {
            throw new ApiException('Unit tidak tersedia.', 'UNIT_NOT_AVAILABLE', 409);
        }
        if ($unit->administrative_status !== 'active') {
            throw new ApiException('Truk tidak aktif.', 'UNIT_INACTIVE');
        }
        $endLocalDate = $end->setTimezone(config('company.timezone', 'Asia/Jakarta'))->toDateString();
        if (! $unit->inspection_valid_until || ! $unit->registration_valid_until
            || $unit->inspection_valid_until->lt($endLocalDate) || $unit->registration_valid_until->lt($endLocalDate)) {
            throw new ApiException('Dokumen truk belum lengkap atau kedaluwarsa.', 'UNIT_DOCUMENT_EXPIRED');
        }
        if ($unit->supported_container_size !== $item->container_size || $container->size !== $item->container_size) {
            throw new ApiException('Ukuran truk, kontainer, dan muatan tidak sesuai.', 'CONTAINER_SIZE_MISMATCH');
        }
        $licenseExpiry = $driver->license_expires_at ?: $driver->masa_berlaku_sim;
        if (! $driver->is_active || ! $driver->user?->is_active || ! $licenseExpiry || $licenseExpiry->lt($endLocalDate)) {
            throw new ApiException('Supir tidak aktif atau SIM belum diisi / tidak berlaku sampai perjalanan selesai.', 'DRIVER_UNAVAILABLE');
        }
        if (! $container->is_active || $container->condition_status !== 'good') {
            throw new ApiException('Kontainer tidak aktif atau kondisinya tidak layak.', 'CONTAINER_UNAVAILABLE');
        }
    }

    public function assertNoConflict(int $unitId, int $driverId, int $containerId, CarbonImmutable $start, CarbonImmutable $end, ?int $exceptTrip = null): void
    {
        $bufferedEnd = $end->addMinutes(config('company.assignment_buffer_minutes', 60));
        $query = Trip::query()->whereNotIn('status', ['cancelled', 'completed', 'failed'])
            ->where(function ($query) use ($unitId, $driverId, $containerId) {
                $query->where('unit_id', $unitId)->orWhere('driver_id', $driverId)->orWhere('container_id', $containerId);
            })
            ->where(function ($query) use ($start, $bufferedEnd) {
                $query->where('planned_start_at', '<', $bufferedEnd)->where('planned_end_at', '>', $start);
            });
        if ($exceptTrip) {
            $query->whereKeyNot($exceptTrip);
        }
        if ($query->exists()) {
            throw new ApiException('Truk, supir, atau kontainer berbenturan dengan jadwal lain.', 'RESOURCE_SCHEDULE_CONFLICT');
        }

        $activeTrip = Trip::query()->whereIn('status', ['in_transit', 'arrived'])
            ->where(function ($query) use ($unitId, $driverId, $containerId) {
                $query->where('unit_id', $unitId)->orWhere('driver_id', $driverId)->orWhere('container_id', $containerId);
            });
        if ($exceptTrip) {
            $activeTrip->whereKeyNot($exceptTrip);
        }
        if ($activeTrip->exists()) {
            throw new ApiException('Sumber daya masih dipakai perjalanan yang belum selesai.', 'RESOURCE_IN_ACTIVE_TRIP');
        }

        $maintenanceConflict = DB::table('maintenances')->where('unit_id', $unitId)
            ->whereIn('status', ['scheduled', 'in_progress', 'sedang_servis'])
            ->where(function ($query) use ($start, $bufferedEnd) {
                $query->where('scheduled_start_at', '<', $bufferedEnd)->where('scheduled_end_at', '>', $start);
            })->exists();
        if ($maintenanceConflict) {
            throw new ApiException('Truk berbenturan dengan jadwal maintenance.', 'UNIT_MAINTENANCE_CONFLICT');
        }
    }
}
