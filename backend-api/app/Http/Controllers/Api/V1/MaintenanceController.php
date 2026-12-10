<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Maintenance;
use App\Services\MaintenanceService;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Support\Audit;

class MaintenanceController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Maintenance::class);
        $input = $request->validate([
            'status' => ['nullable', 'in:scheduled,in_progress,completed,cancelled'],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $dateFrom = $request->input('date_from');
                if ($value && $dateFrom && $value < $dateFrom) {
                    $fail('Tanggal sampai harus sama atau setelah tanggal dari.');
                }
            }],
            'category' => ['nullable', 'in:sparepart,jasa'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $timezone = config('company.timezone');
        $dateFrom = isset($input['date_from']) ? CarbonImmutable::parse($input['date_from'], $timezone)->startOfDay()->utc() : null;
        $dateTo = isset($input['date_to']) ? CarbonImmutable::parse($input['date_to'], $timezone)->endOfDay()->utc() : null;
        $rows = Maintenance::with(['unit', 'items'])
            ->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($input['unit_id'] ?? null, fn ($query, $unitId) => $query->where('unit_id', $unitId))
            ->when($dateFrom, fn ($query, $date) => $query->where('actual_end_at', '>=', $date))
            ->when($dateTo, fn ($query, $date) => $query->where('actual_end_at', '<=', $date))
            ->when($input['category'] ?? null, function ($query, $category): void {
                $query->whereHas('items', function ($items) use ($category): void {
                    $category === 'sparepart'
                        ? $items->whereNotNull('spare_part_name')->where('spare_part_name', '!=', '')
                        : $items->whereNull('spare_part_name');
                });
            })
            ->latest('scheduled_start_at')->paginate($input['per_page'] ?? 25);
        return response()->json(['data' => $rows->getCollection()->map(fn ($item) => $this->present($item)), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]]);
    }

    public function store(Request $request, MaintenanceService $service)
    {
        Gate::authorize('create', Maintenance::class);
        $input = $request->validate([
            'unit_id' => ['required', 'integer', 'exists:units,id'], 'type' => ['required', 'in:preventive,corrective'],
            'scheduled_start_at' => ['required', 'date'], 'scheduled_end_at' => ['required', 'date', 'after:scheduled_start_at'],
            'complaint' => ['required', 'string', 'min:3', 'max:5000'], 'estimated_cost' => ['nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
        ]);
        $record = $service->schedule($request->user(), $input);
        return response()->json(['data' => $this->present($record->load('unit'))], 201);
    }

    public function show(Maintenance $maintenance)
    {
        Gate::authorize('view', $maintenance);
        return response()->json(['data' => $this->present($maintenance->load(['unit', 'items']))]);
    }

    public function update(Request $request, Maintenance $maintenance, MaintenanceService $service)
    {
        Gate::authorize('update', $maintenance);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'scheduled_start_at' => ['sometimes', 'required', 'date'],
            'scheduled_end_at' => ['sometimes', 'required', 'date'], 'complaint' => ['sometimes', 'required', 'string', 'max:5000'],
            'estimated_cost' => ['sometimes', 'required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
        ]);
        return response()->json(['data' => $this->present($service->updateSchedule($request->user(), $maintenance->id, $input))]);
    }

    public function destroy(Request $request, Maintenance $maintenance, Audit $audit)
    {
        Gate::authorize('delete', $maintenance);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $maintenance, $input, $audit) {
            $record = Maintenance::query()->whereKey($maintenance->id)->lockForUpdate()->firstOrFail();
            if ($record->version !== $input['version']) throw new ApiException('Maintenance berubah. Muat ulang.', 'STALE_VERSION');
            if ($record->status !== 'scheduled') throw new ApiException('Hanya jadwal yang belum dimulai dapat dihapus.', 'MAINTENANCE_NOT_DELETABLE', 409);
            $audit->record($request->user(), 'maintenance.deleted', 'maintenance', $record->id, null, ['number' => $record->number]);
            $record->items()->delete();
            $record->delete();
        }, 3);

        return response()->noContent();
    }

    public function start(Request $request, Maintenance $maintenance, MaintenanceService $service)
    {
        Gate::authorize('update', $maintenance);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1'], 'odometer_km' => ['required', 'integer', 'min:0']]);
        return response()->json(['data' => $this->present($service->start($request->user(), $maintenance->id, $input['version'], $input['odometer_km'])->load(['unit', 'items']))]);
    }

    public function items(Request $request, Maintenance $maintenance, MaintenanceService $service)
    {
        Gate::authorize('update', $maintenance);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.work_description' => ['required', 'string', 'max:180'], 'items.*.spare_part_name' => ['nullable', 'string', 'max:160'],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:100000'], 'items.*.parts_unit_price' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
            'items.*.labor_cost' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'], 'items.*.notes' => ['nullable', 'string', 'max:2000'],
        ]);
        return response()->json(['data' => $this->present($service->replaceItems($request->user(), $maintenance->id, $input['version'], $input['items']) )]);
    }

    public function complete(Request $request, Maintenance $maintenance, MaintenanceService $service)
    {
        Gate::authorize('update', $maintenance);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'release_check_passed' => ['required', 'boolean', 'accepted'],
            'actual_end_at' => ['nullable', 'date'], 'odometer_km' => ['nullable', 'integer', 'min:0'],
            'next_due_date' => ['nullable', 'date', 'after:today'], 'next_due_odometer_km' => ['nullable', 'integer', 'min:0'],
        ]);
        return response()->json(['data' => $this->present($service->complete($request->user(), $maintenance->id, $input))]);
    }

    public function cancel(Request $request, Maintenance $maintenance, MaintenanceService $service)
    {
        Gate::authorize('update', $maintenance);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        return response()->json(['data' => $this->present($service->cancel($request->user(), $maintenance->id, $input['version'], $input['reason']))]);
    }

    private function present(Maintenance $record): array
    {
        return [
            'id' => $record->id, 'number' => $record->number, 'type' => $record->type, 'status' => $record->status,
            'version' => $record->version, 'complaint' => $record->complaint,
            'unit' => $record->unit ? ['id' => $record->unit->id, 'code' => $record->unit->code, 'license_plate' => $record->unit->license_plate] : null,
            'scheduled_start_at' => $record->scheduled_start_at?->toISOString(), 'scheduled_end_at' => $record->scheduled_end_at?->toISOString(),
            'actual_start_at' => $record->actual_start_at?->toISOString(), 'actual_end_at' => $record->actual_end_at?->toISOString(),
            'estimated_cost' => $record->estimated_cost, 'actual_cost' => $record->actual_cost,
            'odometer_km' => $record->odometer_km, 'release_check_passed' => $record->release_check_passed,
            'next_due_date' => $record->next_due_date?->toDateString(), 'next_due_odometer_km' => $record->next_due_odometer_km,
            'items' => $record->items->map(fn ($item) => ['id' => $item->id, 'work_description' => $item->work_description, 'spare_part_name' => $item->spare_part_name, 'quantity' => $item->quantity, 'parts_unit_price' => $item->parts_unit_price, 'labor_cost' => $item->labor_cost]),
        ];
    }
}
