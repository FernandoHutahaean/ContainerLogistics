<?php

namespace App\Services;

use App\Events\DeliveryOrderLocationUpdated;
use App\Models\DeliveryOrder;
use App\Models\Trip;
use App\Models\TripLocation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class DeliveryLocationRecorder
{
    public function record(DeliveryOrder $order, array $point): void
    {
        $recordedAt = CarbonImmutable::parse($point['recorded_at'] ?? now())->utc();
        $trips = Trip::query()
            ->whereIn('delivery_order_item_id', DB::table('delivery_order_items')->select('id')->where('delivery_order_id', $order->id))
            ->where('driver_id', $order->driver_id)
            ->whereIn('status', ['in_transit', 'arrived', 'completed'])
            ->get();

        foreach ($trips as $trip) {
            TripLocation::create([
                'trip_id' => $trip->id,
                'latitude' => $point['latitude'],
                'longitude' => $point['longitude'],
                'accuracy_m' => $point['accuracy_m'] ?? null,
                'speed_kph' => $point['speed_kph'] ?? $point['speed'] ?? null,
                'recorded_at' => $recordedAt,
                'received_at' => now(),
                'client_event_id' => (string) Str::uuid(),
            ]);

            try {
                event(new DeliveryOrderLocationUpdated([
                    'delivery_order_id' => $order->id,
                    'driver_id' => $order->driver_id,
                    'trip_id' => $trip->id,
                    'latitude' => (float) $point['latitude'],
                    'longitude' => (float) $point['longitude'],
                    'accuracy_m' => $point['accuracy_m'] ?? null,
                    'speed_kph' => $point['speed_kph'] ?? $point['speed'] ?? null,
                    'recorded_at' => $recordedAt->toISOString(),
                ]));
            } catch (\Throwable $error) {
                Log::warning('Reverb location event could not be delivered.', ['exception' => $error::class]);
            }
        }
    }
}