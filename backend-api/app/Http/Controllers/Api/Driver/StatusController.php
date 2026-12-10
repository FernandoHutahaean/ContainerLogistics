<?php

namespace App\Http\Controllers\Api\Driver;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\GpsLog;
use App\Services\DeliveryLocationRecorder;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

class StatusController extends Controller
{
    public function storeGps(Request $request, DeliveryLocationRecorder $locations)
    {
        $input = $request->validate([
            'delivery_order_id' => ['required', 'integer', 'exists:delivery_orders,id'],
            'latitude' => ['required_without:points', 'numeric', 'between:-90,90'],
            'longitude' => ['required_without:points', 'numeric', 'between:-180,180'],
            'speed' => ['nullable', 'numeric', 'between:0,300'],
            'recorded_at' => ['required_without:points', 'date'],
            'points' => ['nullable', 'array', 'min:1', 'max:100'],
            'points.*.latitude' => ['required_with:points', 'numeric', 'between:-90,90'],
            'points.*.longitude' => ['required_with:points', 'numeric', 'between:-180,180'],
            'points.*.speed' => ['nullable', 'numeric', 'between:0,300'],
            'points.*.recorded_at' => ['required_with:points', 'date'],
        ]);
        $order = DeliveryOrder::query()->whereKey($input['delivery_order_id'])
            ->where('driver_id', $request->user()->driver->id)->firstOrFail();
        if ($order->status_mobile !== 'dalam_perjalanan') {
            throw new ApiException('DO tidak sedang dalam perjalanan.', 'DO_NOT_IN_TRANSIT', 409);
        }
        $points = $input['points'] ?? [$input];
        foreach ($points as $point) {
            if (CarbonImmutable::parse($point['recorded_at'])->greaterThan(now()->addMinutes(5))) {
                throw new ApiException('Waktu GPS tidak boleh lebih dari lima menit di masa depan.', 'GPS_TIME_INVALID', 422);
            }
        }
        foreach ($points as $point) {
            $recordedAt = CarbonImmutable::parse($point['recorded_at'])->utc();
            GpsLog::create([
                'delivery_order_id' => $order->id,
                'unit_id' => $order->unit_id,
                'latitude' => $point['latitude'],
                'longitude' => $point['longitude'],
                'speed' => $point['speed'] ?? null,
                'recorded_at' => $recordedAt,
            ]);
            $locations->record($order, [...$point, 'recorded_at' => $recordedAt]);
        }
        return response()->json(['status' => 'success', 'message' => 'Lokasi tersimpan.', 'data' => ['saved' => count($points)]], 201);
    }

    public function unitStatus(Request $request)
    {
        $order = DeliveryOrder::query()->where('driver_id', $request->user()->driver->id)
            ->whereNotNull('unit_id')->with('unit')->orderByDesc('tanggal_muat')->orderByDesc('id')->first();
        if (! $order?->unit) {
            return response()->json(['status' => 'success', 'message' => 'Belum ada unit yang ditugaskan.', 'data' => ['unit' => null, 'servis_aktif' => null, 'riwayat_servis' => []]]);
        }
        $unit = $order->unit;
        $activeMaintenance = $unit->maintenances()->whereIn('status', ['scheduled', 'in_progress', 'sedang_servis'])->latest('id')->first();
        $history = $unit->maintenances()->latest('id')->limit(3)->get();
        return response()->json(['status' => 'success', 'message' => 'Berhasil.', 'data' => [
            'unit' => [
                'id' => $unit->id,
                'kode_unit' => $unit->kode_unit ?: $unit->code,
                'nomor_polisi' => $unit->nomor_polisi ?: $unit->license_plate,
                'merk' => $unit->merk,
                'jenis_kendaraan' => $unit->jenis_kendaraan,
                'tahun' => $unit->tahun,
                'odometer_km' => $unit->odometer_km,
                'oli_pct' => (int) ($unit->oli_pct ?? 85),
                'ban_pct' => (int) ($unit->ban_pct ?? 90),
                'rem_pct' => (int) ($unit->rem_pct ?? 95),
                'status' => $unit->status,
            ],
            'issue_reports' => \App\Models\VehicleIssueReport::query()
                ->where('unit_id', $unit->id)
                ->latest('id')
                ->limit(5)
                ->get()
                ->map(fn ($issue) => [
                    'id' => $issue->id,
                    'category' => $issue->category,
                    'severity' => $issue->severity,
                    'description' => $issue->description,
                    'status' => $issue->status,
                    'auto_lock_triggered' => (bool) $issue->auto_lock_triggered,
                    'created_at' => $issue->created_at?->toISOString(),
                ])->values(),
            'servis_aktif' => $activeMaintenance ? [
                'kode_servis' => $activeMaintenance->kode_servis ?: $activeMaintenance->number,
                'keluhan_kerusakan' => $activeMaintenance->keluhan_kerusakan ?: $activeMaintenance->complaint,
                'tanggal_masuk' => ($activeMaintenance->tanggal_masuk ?: $activeMaintenance->scheduled_start_at)?->toDateString(),
            ] : null,
            'riwayat_servis' => $history->map(fn ($maintenance) => [
                'kode_servis' => $maintenance->kode_servis ?: $maintenance->number,
                'tanggal_masuk' => ($maintenance->tanggal_masuk ?: $maintenance->scheduled_start_at)?->toDateString(),
                'tanggal_selesai' => ($maintenance->tanggal_selesai ?: $maintenance->actual_end_at)?->toDateString(),
                'keluhan_kerusakan' => $maintenance->keluhan_kerusakan ?: $maintenance->complaint,
                'status' => in_array($maintenance->status, ['completed', 'selesai'], true) ? 'selesai' : 'sedang_servis',
            ])->values(),
        ]]);
    }

    public function notifications(Request $request)
    {
        $filters = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'unread' => ['nullable', 'boolean'],
        ]);
        $query = $request->user()->notifications()->latest();
        if (($filters['unread'] ?? false) === true) {
            $query->whereNull('read_at');
        }
        $rows = $query->paginate($filters['per_page'] ?? 20);
        return response()->json([
            'status' => 'success', 'message' => 'Berhasil.',
            'data' => $rows->getCollection()->map(fn ($notification) => [
                'id' => $notification->id,
                'type' => $notification->type,
                'title' => $notification->data['title'] ?? $notification->type,
                'body' => $notification->data['body'] ?? $notification->data['message'] ?? '',
                'data' => $notification->data,
                'read_at' => $notification->read_at?->toISOString(),
                'created_at' => $notification->created_at?->toISOString(),
            ]),
            'meta' => [
                'current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(),
                'per_page' => $rows->perPage(), 'total' => $rows->total(),
                'unread_count' => $request->user()->unreadNotifications()->count(),
            ],
        ]);
    }

    public function read(Request $request, string $notification)
    {
        $request->user()->notifications()->whereKey($notification)->firstOrFail()->markAsRead();
        return response()->json(['status' => 'success', 'message' => 'Notifikasi ditandai dibaca.', 'data' => null]);
    }

    public function readAll(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);
        return response()->json(['status' => 'success', 'message' => 'Semua notifikasi ditandai dibaca.', 'data' => null]);
    }

    public function updateDutyStatus(Request $request)
    {
        $input = $request->validate([
            'status_tugas' => ['required', 'string', 'in:standby,bertugas,istirahat'],
        ]);
        $driver = $request->user()->driver;
        $driver->update(['status_tugas' => $input['status_tugas']]);

        return response()->json([
            'status' => 'success',
            'message' => 'Status pengemudi diperbarui.',
            'data' => ['status_tugas' => $driver->status_tugas],
        ]);
    }
}
