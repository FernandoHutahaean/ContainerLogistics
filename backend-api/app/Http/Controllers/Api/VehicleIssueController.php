<?php

namespace App\Http\Controllers\Api;

use App\Events\VehicleIssueReported;
use App\Events\VehicleStatusUpdated;
use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\Maintenance;
use App\Models\Unit;
use App\Models\User;
use App\Models\VehicleIssueReport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class VehicleIssueController extends Controller
{
    public function driverStore(Request $request)
    {
        $input = $request->validate([
            'category' => ['required', 'string', 'max:80'],
            'severity' => ['required', 'string', 'in:rendah,sedang,normal,tinggi,kritis,darurat'],
            'description' => ['required', 'string', 'min:3', 'max:2000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
        ]);

        $normalizedSeverity = match ($input['severity']) {
            'rendah', 'sedang' => 'normal',
            'kritis' => 'darurat',
            default => $input['severity'],
        };

        $driver = $request->user()->driver;
        $order = DeliveryOrder::query()
            ->where('driver_id', $driver->id)
            ->whereNotNull('unit_id')
            ->with('unit')
            ->orderByDesc('id')
            ->first();

        $unit = $order?->unit ?: Unit::query()->orderBy('id')->firstOrFail();
        $photoPath = $request->file('photo')
            ? $request->file('photo')->store('vehicle-issues/'.$unit->id, 'public')
            : null;

        $issue = VehicleIssueReport::create([
            'unit_id' => $unit->id,
            'driver_id' => $driver->id,
            'category' => trim($input['category']),
            'severity' => $normalizedSeverity,
            'description' => trim($input['description']),
            'photo_path' => $photoPath,
            'status' => 'open',
            'auto_lock_triggered' => false,
        ]);

        $issue->load(['unit', 'driver.user']);

        // Notify mechanics & admins
        User::query()->whereIn('role', ['super_admin', 'admin', 'mekanik'])->where('is_active', true)->get()
            ->each(function (User $staff) use ($issue, $unit): void {
                $staff->notifications()->create([
                    'id' => (string) Str::uuid(),
                    'type' => 'vehicle_issue_reported',
                    'data' => [
                        'title' => 'Laporan Kendala Unit: '.$unit->license_plate,
                        'body' => $issue->category.' ('.strtoupper($issue->severity).') — '.$issue->description,
                        'issue_id' => $issue->id,
                        'unit_id' => $unit->id,
                    ],
                ]);
            });

        $presented = $this->present($issue);
        try {
            event(new VehicleIssueReported($presented));
        } catch (Throwable $error) {
            Log::warning('Reverb vehicle issue broadcast failed.', ['exception' => $error::class]);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Laporan kendala berhasil dikirim ke Mekanik & Admin PJL.',
            'data' => $presented,
        ], 201);
    }

    public function index(Request $request)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin', 'mekanik'], true), 403);
        $issues = VehicleIssueReport::query()
            ->with(['unit', 'driver.user', 'handler'])
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        return response()->json([
            'data' => $issues->map(fn (VehicleIssueReport $issue) => $this->present($issue))->values(),
        ]);
    }

    public function update(Request $request, VehicleIssueReport $issue)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'mekanik'], true), 403);
        $input = $request->validate([
            'status' => ['sometimes', 'required', 'in:open,in_review,resolved'],
            'trigger_auto_lock' => ['sometimes', 'boolean'],
            'oli_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'ban_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
            'rem_pct' => ['sometimes', 'integer', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($request, $issue, $input): void {
            $unit = Unit::query()->whereKey($issue->unit_id)->lockForUpdate()->firstOrFail();

            $healthUpdates = collect($input)->only(['oli_pct', 'ban_pct', 'rem_pct'])->all();
            if ($healthUpdates) {
                $unit->update($healthUpdates);
            }

            if (! empty($input['trigger_auto_lock']) && $unit->status === 'tersedia') {
                $unit->update(['status' => 'terkunci_servis']);
                $issue->auto_lock_triggered = true;
            }

            if (isset($input['status'])) {
                $issue->status = $input['status'];
                $issue->handled_by = $request->user()->id;
                if ($input['status'] === 'resolved') {
                    $issue->resolved_at = now();
                    if ($issue->auto_lock_triggered && $unit->status === 'terkunci_servis'
                        && ! Maintenance::query()->where('unit_id', $unit->id)->whereIn('status', ['scheduled', 'in_progress'])->exists()) {
                        $unit->update(['status' => 'tersedia']);
                    }
                }
            }
            $issue->save();
        });

        $issue->refresh()->load(['unit', 'driver.user', 'handler']);
        try {
            event(new VehicleStatusUpdated([
                'unit_id' => $issue->unit_id,
                'driver_id' => $issue->driver_id,
                'status' => $issue->unit->status,
                'oli_pct' => $issue->unit->oli_pct,
                'ban_pct' => $issue->unit->ban_pct,
                'rem_pct' => $issue->unit->rem_pct,
            ]));
        } catch (Throwable $error) {
            Log::warning('Reverb vehicle status broadcast failed.', ['exception' => $error::class]);
        }

        return response()->json(['data' => $this->present($issue)]);
    }

    private function present(VehicleIssueReport $issue): array
    {
        return [
            'id' => $issue->id,
            'unit_id' => $issue->unit_id,
            'unit_plate' => $issue->unit?->nomor_polisi ?: $issue->unit?->license_plate,
            'unit_merk' => $issue->unit?->merk,
            'unit_status' => $issue->unit?->status,
            'driver_id' => $issue->driver_id,
            'driver_name' => $issue->driver?->user?->name ?: 'Supir',
            'category' => $issue->category,
            'severity' => $issue->severity,
            'description' => $issue->description,
            'photo_url' => $issue->photo_path ? asset('storage/'.ltrim($issue->photo_path, '/')) : null,
            'status' => $issue->status,
            'auto_lock_triggered' => (bool) $issue->auto_lock_triggered,
            'handled_by' => $issue->handler?->name,
            'resolved_at' => $issue->resolved_at?->toISOString(),
            'created_at' => $issue->created_at?->toISOString(),
        ];
    }
}
