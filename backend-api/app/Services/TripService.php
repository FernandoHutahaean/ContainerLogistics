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
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class TripService
{
    public function __construct(private Audit $audit, private AssignmentService $assignments) {}

    public function transition(User $actor, int $tripId, array $input): Trip
    {
        return DB::transaction(function () use ($actor, $tripId, $input) {
            $reference = Trip::query()->findOrFail($tripId);
            $itemReference = DeliveryOrderItem::query()->findOrFail($reference->delivery_order_item_id);
            $order = DeliveryOrder::query()->whereKey($itemReference->delivery_order_id)->lockForUpdate()->firstOrFail();
            $item = DeliveryOrderItem::query()->whereKey($itemReference->id)->lockForUpdate()->firstOrFail();
            $unit = Unit::query()->whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $driver = Driver::query()->whereKey($reference->driver_id)->lockForUpdate()->firstOrFail();
            $container = Container::query()->whereKey($reference->container_id)->lockForUpdate()->firstOrFail();
            $trip = Trip::query()->whereKey($tripId)->lockForUpdate()->firstOrFail();

            if ($actor->role !== 'supir' || $driver->user_id !== $actor->id) {
                throw new ApiException('Tugas ini bukan milik akun Anda.', 'TRIP_NOT_OWNED', 404);
            }
            if ($trip->version !== $input['version']) {
                throw new ApiException('Perjalanan berubah di server. Muat ulang dan tinjau kembali.', 'STALE_VERSION');
            }

            $from = $trip->status;
            $to = $input['to_status'];
            if (! in_array($to, \App\Enums\TripStatus::from($from)->allowedTransitions(), true)) {
                throw new ApiException('Perubahan status perjalanan tidak diizinkan.', 'INVALID_STATUS_TRANSITION');
            }

            if ($to === 'in_transit') {
                $containerConfirmed = $trip->container_number_confirmed_at !== null;
                $initialPhoto = $trip->proofs()->where('uploaded_by', $actor->id)->where('kind', 'initial_photo')->where('state', 'ready')->exists();
                if (! $containerConfirmed || ! $initialPhoto) {
                    throw new ApiException('Konfirmasi nomor kontainer dan foto kondisi awal wajib tersimpan.', 'TRIP_REQUIREMENTS_MISSING', 422, [
                        'container_number_confirmed' => ! $containerConfirmed,
                        'initial_photo_ready' => ! $initialPhoto,
                    ]);
                }
                $this->assignments->assertResourcesUsable($unit, $driver, $container, $item, CarbonImmutable::parse($trip->planned_end_at));
                $this->assertUnitCanStart($unit, $trip, CarbonImmutable::parse($trip->planned_end_at));
                $trip->started_at = now();
                if ($order->status === 'confirmed') {
                    $order->update(['status' => 'in_progress', 'version' => $order->version + 1]);
                }
            }

            if ($to === 'completed') {
                if (! $order->checkpoints()->where('kode_checkpoint', \App\Enums\DeliveryCheckpoint::EmptyContainerDropped->value)->exists()) {
                    throw new ApiException('Perjalanan hanya dapat diselesaikan setelah checkpoint CP6 di Depo Pengembalian.', 'CP6_REQUIRED', 409);
                }
                $pod = $trip->proofs()->where('uploaded_by', $actor->id)->where('kind', 'pod')->where('state', 'ready')->whereNotNull('recipient_name')->first();
                $finalPhoto = $trip->proofs()->where('uploaded_by', $actor->id)->where('kind', 'final_photo')->where('state', 'ready')->exists();
                if (! $pod || ! $finalPhoto) {
                    throw new ApiException('Nama penerima, foto POD, dan foto kondisi akhir wajib tersimpan.', 'TRIP_REQUIREMENTS_MISSING', 422);
                }
                $trip->completed_at = now();
            }

            if ($to === 'accepted') {
                $trip->accepted_at = now();
            }
            if ($to === 'arrived') {
                $trip->arrived_at = now();
            }

            $trip->status = $to;
            $trip->version++;
            $trip->save();
            $trip->histories()->create([
                'from_status' => $from,
                'to_status' => $to,
                'actor_id' => $actor->id,
                'occurred_at' => now(),
                'client_occurred_at' => $input['client_occurred_at'] ?? null,
                'reason' => $input['notes'] ?? null,
                'client_event_id' => $input['client_event_id'],
            ]);
            $this->audit->record($actor, 'trip.status.'.$to, 'trip', $trip->id, ['status' => $to], ['status' => $from]);

            if ($to === 'completed') {
                $this->refreshOrderStatus($order);
            }


            return $trip->fresh();
        }, 3);
    }

    private function assertUnitCanStart(Unit $unit, Trip $trip, CarbonImmutable $end): void
    {
        if ($unit->status === 'terkunci_servis') {
            throw new ApiException('Unit sedang dalam servis bengkel.', 'UNIT_SERVICE_LOCKED', 409);
        }
        if ($unit->administrative_status !== 'active' || ! $unit->inspection_valid_until || ! $unit->registration_valid_until
            || $unit->inspection_valid_until->lt($end->toDateString()) || $unit->registration_valid_until->lt($end->toDateString())) {
            throw new ApiException('Dokumen atau status truk tidak lagi memenuhi syarat.', 'UNIT_NOT_STARTABLE');
        }
        $bufferedEnd = $end->addMinutes(config('company.assignment_buffer_minutes', 60));
        $maintenance = DB::table('maintenances')->where('unit_id', $unit->id)
            ->whereIn('status', ['scheduled', 'in_progress'])
            ->where('scheduled_start_at', '<', $bufferedEnd)
            ->where('scheduled_end_at', '>', $trip->planned_start_at)->exists();
        if ($maintenance) {
            throw new ApiException('Truk dijadwalkan untuk maintenance selama perjalanan.', 'UNIT_MAINTENANCE_CONFLICT');
        }
    }

    private function refreshOrderStatus(DeliveryOrder $order): void
    {
        $items = $order->items()->withCount(['trips as completed_trips_count' => fn ($query) => $query->where('status', 'completed')])->get();
        $complete = $items->isNotEmpty() && $items->every(fn ($item) => $item->completed_trips_count >= $item->quantity);
        if ($complete) {
            $order->update(['status' => 'completed', 'version' => $order->version + 1]);
        }
    }
}
