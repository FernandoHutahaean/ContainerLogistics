<?php

namespace App\Services;

use App\Enums\DeliveryCheckpoint;
use App\Enums\TripStatus;
use App\Models\Trip;
use Illuminate\Support\Facades\URL;

class TripPresenter
{
    public function make(Trip $trip): array
    {
        $trip->loadMissing([
            'deliveryOrderItem.deliveryOrder.customer', 'deliveryOrderItem.deliveryOrder.gpsLogs', 'deliveryOrderItem.deliveryOrder.checkpoints', 'unit', 'container', 'driver.user',
            'histories', 'proofs', 'locations',
        ]);

        $deliveryOrder = $trip->deliveryOrderItem->deliveryOrder;
        $locationHistory = $trip->locations->map(fn ($location) => [
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'accuracy_m' => $location->accuracy_m,
            'speed_kph' => $location->speed_kph,
            'recorded_at' => $location->recorded_at?->toISOString(),
        ])->merge($deliveryOrder->gpsLogs->map(fn ($location) => [
            'latitude' => $location->latitude,
            'longitude' => $location->longitude,
            'accuracy_m' => null,
            'speed_kph' => $location->speed,
            'recorded_at' => $location->recorded_at?->toISOString(),
        ]))->unique(fn (array $point) => implode('|', [$point['latitude'], $point['longitude'], $point['recorded_at']]))
            ->sortBy('recorded_at')->values();
        $checkpoints = $deliveryOrder->checkpoints->map(fn ($checkpoint) => [
            'kode_checkpoint' => $checkpoint->kode_checkpoint,
            'label' => DeliveryCheckpoint::from($checkpoint->kode_checkpoint)->label(),
            'lokasi' => $checkpoint->lokasi,
            'latitude' => $checkpoint->latitude,
            'longitude' => $checkpoint->longitude,
            'accuracy_m' => $checkpoint->accuracy_m,
            'is_mock_location' => (bool) $checkpoint->is_mock_location,
            'notes' => $checkpoint->notes,
            'proof_photo_url' => $checkpoint->proof_photo_path ? asset('storage/'.ltrim($checkpoint->proof_photo_path, '/')) : null,
            'checked_in_at' => $checkpoint->checked_in_at?->toISOString(),
        ])->values();
        $driverUserId = $trip->driver->user_id;
        $proofReady = fn (string $kind) => $trip->proofs->contains(fn ($proof) =>
            $proof->kind === $kind && $proof->state === 'ready' && $proof->uploaded_by === $driverUserId
        );
        $requirements = [
            'container_number_confirmed' => $trip->container_number_confirmed_at !== null,
            'initial_photo_ready' => $proofReady('initial_photo'),
            'pod_ready' => $proofReady('pod'),
            'final_photo_ready' => $proofReady('final_photo'),
        ];
        $allowed = TripStatus::from($trip->status)->allowedTransitions();
        if (in_array(TripStatus::InTransit->value, $allowed, true)
            && (! $requirements['container_number_confirmed'] || ! $requirements['initial_photo_ready'])) {
            $allowed = [];
        }
        if (in_array(TripStatus::Completed->value, $allowed, true)
            && (! $requirements['pod_ready'] || ! $requirements['final_photo_ready'])) {
            $allowed = [];
        }

        return [
            'id' => $trip->id,
            'number' => $trip->number,
            'version' => $trip->version,
            'assignment_version' => $trip->assignment_version,
            'status' => $trip->status,
            'status_label' => TripStatus::from($trip->status)->label(),
            'delivery_order' => [
                'id' => $trip->deliveryOrderItem->deliveryOrder->id,
                'number' => $trip->deliveryOrderItem->deliveryOrder->number,
                'sumber_do' => $trip->deliveryOrderItem->deliveryOrder->sumber_do,
                'no_do_perusahaan' => $trip->deliveryOrderItem->deliveryOrder->no_do_perusahaan,
                'file_do_perusahaan' => $trip->deliveryOrderItem->deliveryOrder->file_do_perusahaan,
                'external_do_url' => $trip->deliveryOrderItem->deliveryOrder->file_do_perusahaan
                    ? URL::temporarySignedRoute('driver.documents.external-do', now()->addDays(7), ['deliveryOrder' => $trip->deliveryOrderItem->deliveryOrder->id], false)
                    : null,
                'no_bl' => $trip->deliveryOrderItem->deliveryOrder->no_bl,
                'no_aju' => $trip->deliveryOrderItem->deliveryOrder->no_aju,
                'nama_kapal' => $trip->deliveryOrderItem->deliveryOrder->nama_kapal,
                'tgl_tiba' => $trip->deliveryOrderItem->deliveryOrder->tgl_tiba?->toDateString(),
                'lokasi_pickup_depo' => $deliveryOrder->lokasi_pickup_depo,
                'depo_kembali' => $deliveryOrder->depo_kembali,
                'kota_tujuan' => $trip->deliveryOrderItem->deliveryOrder->kota_tujuan,
                'lokasi_depo_asal' => $trip->deliveryOrderItem->deliveryOrder->lokasi_pickup_depo ?: ($trip->deliveryOrderItem->deliveryOrder->lokasi_depo_asal ?: $trip->deliveryOrderItem->deliveryOrder->origin_name),
            ],
            'no_surat_jalan_pjl' => $trip->no_surat_jalan_pjl,
            'status_sj_pjl' => $trip->status_sj_pjl,
            'waybill_pdf_url' => URL::temporarySignedRoute('driver.documents.waybill', now()->addMinutes(30), ['trip' => $trip->id], false),
            'customer' => ['name' => $trip->deliveryOrderItem->deliveryOrder->customer->name],
            'origin' => [
                'name' => $trip->deliveryOrderItem->deliveryOrder->origin_name,
                'address' => $trip->deliveryOrderItem->deliveryOrder->origin_address,
            ],
            'destination' => [
                'name' => $trip->deliveryOrderItem->deliveryOrder->destination_name,
                'address' => $trip->deliveryOrderItem->deliveryOrder->destination_address,
            ],
            'unit' => ['id' => $trip->unit->id, 'license_plate' => $trip->unit->license_plate],
            'container' => ['id' => $trip->container->id, 'number' => $trip->container->number, 'size' => $trip->container->size],
            'planned_start_at' => $trip->planned_start_at?->toISOString(),
            'planned_end_at' => $trip->planned_end_at?->toISOString(),
            'accepted_at' => $trip->accepted_at?->toISOString(),
            'started_at' => $trip->started_at?->toISOString(),
            'arrived_at' => $trip->arrived_at?->toISOString(),
            'completed_at' => $trip->completed_at?->toISOString(),
            'allowed_transitions' => $allowed,
            'requirements' => $requirements,
            'histories' => $trip->histories->sortBy('occurred_at')->values()->map(fn ($history) => [
                'from_status' => $history->from_status,
                'to_status' => $history->to_status,
                'occurred_at' => $history->occurred_at->toISOString(),
            ]),
            'proofs' => $trip->proofs->where('uploaded_by', $driverUserId)->map(fn ($proof) => [
                'id' => $proof->id,
                'kind' => $proof->kind,
                'state' => $proof->state,
                'recipient_name' => $proof->recipient_name,
                'download_url' => route('api.proofs.download', ['proof' => $proof->id]),
            ])->values(),
            'checkpoints' => $checkpoints,
            'location_history' => $locationHistory,
            'last_location' => $locationHistory->last(),
        ];
    }
}
