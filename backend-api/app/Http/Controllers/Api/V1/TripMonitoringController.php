<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Unit;
use App\Services\AssignmentService;
use App\Services\TripPresenter;
use App\Support\ApiException;
use App\Support\Audit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TripMonitoringController extends Controller
{
    public function index(Request $request, TripPresenter $presenter)
    {
        $input = $request->validate([
            'status' => ['nullable', 'in:assigned,accepted,in_transit,arrived,completed,cancelled,failed'],
            'search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $trips = Trip::query()->with(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'container', 'driver.user', 'histories', 'proofs', 'locations'])
            ->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($input['search'] ?? null, fn ($query, $search) => $query->where('number', 'like', '%'.$search.'%'))
            ->orderByDesc('planned_start_at')->paginate($input['per_page'] ?? 25);
        return response()->json([
            'data' => $trips->getCollection()->map(function ($trip) use ($presenter) {
                return [...$presenter->make($trip), 'driver' => ['id' => $trip->driver->id, 'name' => $trip->driver->user->name, 'employee_code' => $trip->driver->employee_code]];
            }),
            'links' => $trips->linkCollection(),
            'meta' => ['current_page' => $trips->currentPage(), 'last_page' => $trips->lastPage(), 'per_page' => $trips->perPage(), 'total' => $trips->total()],
        ]);
    }

    public function show(Trip $trip, TripPresenter $presenter)
    {
        $trip->load(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'container', 'driver.user', 'histories', 'proofs', 'locations']);
        return response()->json(['data' => [...$presenter->make($trip), 'driver' => ['id' => $trip->driver->id, 'name' => $trip->driver->user->name, 'employee_code' => $trip->driver->employee_code]]]);
    }

    public function cancel(Request $request, Trip $trip, Audit $audit)
    {
        $input = $request->validate(['version' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $updated = DB::transaction(function () use ($request, $trip, $input, $audit) {
            $reference = Trip::findOrFail($trip->id);
            $item = DeliveryOrderItem::findOrFail($reference->delivery_order_item_id);
            DeliveryOrder::whereKey($item->delivery_order_id)->lockForUpdate()->firstOrFail();
            DeliveryOrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            Unit::whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            Driver::whereKey($reference->driver_id)->lockForUpdate()->firstOrFail();
            Container::whereKey($reference->container_id)->lockForUpdate()->firstOrFail();
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $input['version']) throw new ApiException('Perjalanan berubah. Muat ulang.', 'STALE_VERSION');
            if (! in_array($locked->status, ['assigned', 'accepted'], true)) throw new ApiException('Perjalanan hanya dapat dibatalkan sebelum berangkat.', 'TRIP_NOT_CANCELLABLE');
            $before = $locked->status;
            $locked->update(['status' => 'cancelled', 'closed_at' => now(), 'close_reason' => $input['reason'], 'version' => $locked->version + 1]);
            $locked->histories()->create(['from_status' => $before, 'to_status' => 'cancelled', 'actor_id' => $request->user()->id, 'occurred_at' => now(), 'reason' => $input['reason'], 'client_event_id' => (string) Str::uuid()]);
            $audit->record($request->user(), 'trip.cancelled', 'trip', $locked->id, ['status' => 'cancelled'], ['status' => $before], $input['reason']);
            return $locked;
        }, 3);
        return response()->json(['data' => ['id' => $updated->id, 'status' => $updated->status, 'version' => $updated->version]]);
    }

    public function closeException(Request $request, Trip $trip, Audit $audit)
    {
        $input = $request->validate(['version' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $updated = DB::transaction(function () use ($request, $trip, $input, $audit) {
            $reference = Trip::findOrFail($trip->id);
            $item = DeliveryOrderItem::findOrFail($reference->delivery_order_item_id);
            DeliveryOrder::whereKey($item->delivery_order_id)->lockForUpdate()->firstOrFail();
            DeliveryOrderItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            Unit::whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            Driver::whereKey($reference->driver_id)->lockForUpdate()->firstOrFail();
            Container::whereKey($reference->container_id)->lockForUpdate()->firstOrFail();
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $input['version']) throw new ApiException('Perjalanan berubah. Muat ulang.', 'STALE_VERSION');
            if (! in_array($locked->status, ['in_transit', 'arrived'], true)) throw new ApiException('Penutupan pengecualian hanya untuk perjalanan yang sudah berangkat.', 'TRIP_NOT_CLOSABLE');
            $before = $locked->status;
            $locked->update(['status' => 'failed', 'closed_at' => now(), 'close_reason' => $input['reason'], 'version' => $locked->version + 1]);
            $locked->histories()->create(['from_status' => $before, 'to_status' => 'failed', 'actor_id' => $request->user()->id, 'occurred_at' => now(), 'reason' => $input['reason'], 'client_event_id' => (string) Str::uuid()]);
            $audit->record($request->user(), 'trip.exception_closed', 'trip', $locked->id, ['status' => 'failed'], ['status' => $before], $input['reason']);
            return $locked;
        }, 3);
        return response()->json(['data' => ['id' => $updated->id, 'status' => $updated->status, 'version' => $updated->version]]);
    }

    public function reassign(Request $request, Trip $trip, AssignmentService $assignments, Audit $audit)
    {
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'unit_id' => ['required', 'integer', 'exists:units,id'],
            'driver_id' => ['required', 'integer', 'exists:drivers,id'], 'container_id' => ['required', 'integer', 'exists:containers,id'],
            'planned_start_at' => ['required', 'date'], 'planned_end_at' => ['required', 'date', 'after:planned_start_at'],
        ]);
        $updated = DB::transaction(function () use ($request, $trip, $input, $assignments, $audit) {
            $reference = Trip::findOrFail($trip->id);
            $itemReference = DeliveryOrderItem::findOrFail($reference->delivery_order_item_id);
            $order = DeliveryOrder::whereKey($itemReference->delivery_order_id)->lockForUpdate()->firstOrFail();
            $item = DeliveryOrderItem::whereKey($itemReference->id)->lockForUpdate()->firstOrFail();
            $unit = Unit::whereKey($input['unit_id'])->lockForUpdate()->firstOrFail();
            $driver = Driver::whereKey($input['driver_id'])->lockForUpdate()->firstOrFail();
            $container = Container::whereKey($input['container_id'])->lockForUpdate()->firstOrFail();
            $locked = Trip::whereKey($trip->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $input['version']) throw new ApiException('Perjalanan berubah. Muat ulang.', 'STALE_VERSION');
            if (! in_array($locked->status, ['assigned', 'accepted'], true)) throw new ApiException('Penugasan ulang hanya dapat dilakukan sebelum berangkat.', 'TRIP_NOT_REASSIGNABLE');
            $start = CarbonImmutable::parse($input['planned_start_at'])->utc();
            $end = CarbonImmutable::parse($input['planned_end_at'])->utc();
            $before = ['unit_id' => $locked->unit_id, 'driver_id' => $locked->driver_id, 'container_id' => $locked->container_id];
            $assignments->assertResourcesUsable($unit, $driver, $container, $item, $end);
            $assignments->assertNoConflict($unit->id, $driver->id, $container->id, $start, $end, $locked->id);
            $oldStatus = $locked->status;
            $locked->update([
                'unit_id' => $unit->id, 'driver_id' => $driver->id, 'container_id' => $container->id,
                'planned_start_at' => $start, 'planned_end_at' => $end,
                'status' => 'assigned', 'accepted_at' => null,
                'assignment_version' => $locked->assignment_version + 1, 'version' => $locked->version + 1,
            ]);
            $locked->container_number_confirmed_at = null;
            $locked->save();
            $driver->user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'trip_assigned',
                'data' => ['title' => 'Tugas pengiriman diperbarui', 'message' => 'Penugasan '.$locked->number.' diperbarui.', 'trip_id' => $locked->id, 'trip_number' => $locked->number],
            ]);
            if ($oldStatus !== 'assigned') {
                $locked->histories()->create(['from_status' => $oldStatus, 'to_status' => 'assigned', 'actor_id' => $request->user()->id, 'occurred_at' => now(), 'reason' => 'Penugasan diperbarui', 'client_event_id' => (string) Str::uuid()]);
            }
            $audit->record($request->user(), 'trip.reassigned', 'trip', $locked->id, ['unit_id' => $unit->id, 'driver_id' => $driver->id, 'container_id' => $container->id], $before);
            return $locked;
        }, 3);
        return response()->json(['data' => ['id' => $updated->id, 'status' => $updated->status, 'version' => $updated->version, 'assignment_version' => $updated->assignment_version]]);
    }
}
