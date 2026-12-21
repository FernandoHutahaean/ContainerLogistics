<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AvailabilityController extends Controller
{
    public function __invoke(Request $request)
    {
        $input = $request->validate([
            'start' => ['required', 'date'], 'end' => ['required', 'date', 'after:start'],
            'size' => ['required', 'in:20ft,40ft'],
        ]);
        $start = CarbonImmutable::parse($input['start'])->utc();
        $end = CarbonImmutable::parse($input['end'])->utc()->addMinutes((int) config('company.assignment_buffer_minutes', 60));
        $endLocalDate = $end->setTimezone(config('company.timezone', 'Asia/Jakarta'))->toDateString();

        $units = Unit::query()->where('supported_container_size', $input['size'])->where('status', 'tersedia')->orderBy('license_plate')->get()->map(function ($unit) use ($start, $end, $endLocalDate) {
            $reason = null;
            if ($unit->status === 'terkunci_servis') $reason = 'Unit sedang dalam servis bengkel';
            elseif ($unit->status !== 'tersedia') $reason = 'Unit tidak tersedia';
            elseif ($unit->administrative_status !== 'active') $reason = 'Truk tidak aktif';
            elseif (! $unit->inspection_valid_until || $unit->inspection_valid_until->lt($endLocalDate)) $reason = 'KIR tidak berlaku sampai perjalanan selesai';
            elseif (! $unit->registration_valid_until || $unit->registration_valid_until->lt($endLocalDate)) $reason = 'STNK tidak berlaku sampai perjalanan selesai';
            elseif ($this->unitBusy($unit->id, $start, $end)) $reason = 'Berbenturan dengan perjalanan atau maintenance';
            return ['id' => $unit->id, 'code' => $unit->code, 'license_plate' => $unit->license_plate, 'available' => $reason === null, 'reason' => $reason];
        })->values();
        $drivers = Driver::query()->with('user')->where('is_active', true)->orderBy('employee_code')->get()->map(function ($driver) use ($end, $start, $endLocalDate) {
            $reason = null;
            $licenseExpiry = $driver->license_expires_at ?: $driver->masa_berlaku_sim;
            if (! $driver->user || ! $driver->user->is_active) $reason = 'Akun supir tidak aktif';
            elseif (! $licenseExpiry) $reason = 'Masa berlaku SIM belum diisi';
            elseif ($licenseExpiry->lt($endLocalDate)) $reason = 'SIM tidak berlaku sampai perjalanan selesai';
            elseif (Trip::where('driver_id', $driver->id)->whereNotIn('status', ['completed', 'cancelled', 'failed'])
                ->where('planned_start_at', '<', $end)->where('planned_end_at', '>', $start)->exists()) $reason = 'Berbenturan dengan perjalanan lain';
            return ['id' => $driver->id, 'name' => $driver->user?->name ?? 'Supir #'.$driver->id, 'employee_code' => $driver->employee_code, 'available' => $reason === null, 'reason' => $reason];
        })->values();
        $containers = Container::query()->where('size', $input['size'])->orderBy('number')->get()->map(function ($container) use ($start, $end) {
            $reason = null;
            if (! $container->is_active || $container->condition_status !== 'good') $reason = 'Kontainer tidak aktif atau kondisi tidak layak';
            elseif (Trip::where('container_id', $container->id)->whereNotIn('status', ['completed', 'cancelled', 'failed'])
                ->where('planned_start_at', '<', $end)->where('planned_end_at', '>', $start)->exists()) $reason = 'Berbenturan dengan perjalanan lain';
            return ['id' => $container->id, 'number' => $container->number, 'size' => $container->size, 'available' => $reason === null, 'reason' => $reason];
        })->values();

        return response()->json(['data' => ['units' => $units, 'drivers' => $drivers, 'containers' => $containers]]);
    }

    private function unitBusy(int $unitId, CarbonImmutable $start, CarbonImmutable $bufferedEnd): bool
    {
        $trip = Trip::where('unit_id', $unitId)->whereNotIn('status', ['completed', 'cancelled', 'failed'])
            ->where('planned_start_at', '<', $bufferedEnd)->where('planned_end_at', '>', $start)->exists();
        $maintenance = DB::table('maintenances')->where('unit_id', $unitId)->whereIn('status', ['scheduled', 'in_progress', 'sedang_servis'])
            ->where('scheduled_start_at', '<', $bufferedEnd)->where('scheduled_end_at', '>', $start)->exists();
        return $trip || $maintenance;
    }
}
