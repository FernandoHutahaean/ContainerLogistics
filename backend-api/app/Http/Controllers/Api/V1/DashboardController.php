<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Models\Unit;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $role = $request->user()->role;
        $today = CarbonImmutable::now(config('company.timezone'))->startOfDay()->utc();
        $tomorrow = $today->addDay();
        $summary = [];

        if (in_array($role, ['super_admin', 'admin'], true)) {
            $summary += [
                'active_delivery_orders' => DeliveryOrder::whereIn('status', ['confirmed', 'in_progress'])->count(),
                'active_trips' => Trip::whereIn('status', ['in_transit', 'arrived'])->count(),
                'active_maintenance' => Maintenance::where('status', 'in_progress')->count(),
                'available_units' => Unit::where('administrative_status', 'active')->whereDoesntHave('trips', fn ($query) => $query->whereNotIn('status', ['completed', 'cancelled', 'failed'])->where('planned_start_at', '<', $tomorrow)->where('planned_end_at', '>', $today))->whereDoesntHave('maintenances', fn ($query) => $query->whereIn('status', ['scheduled', 'in_progress'])->where('scheduled_start_at', '<', $tomorrow)->where('scheduled_end_at', '>', $today))->count(),
            ];
        }
        if (in_array($role, ['super_admin', 'admin'], true)) {
            $issued = Invoice::where('status', 'issued');
            $summary['issued_invoice_total'] = (string) $issued->sum('total');
            $summary['overdue_invoices'] = $issued->whereDate('due_date', '<', now(config('company.timezone'))->toDateString())->count();
            $summary['payments_received'] = (string) DB::table('payments')->whereDate('paid_at', now(config('company.timezone'))->toDateString())->sum('amount');
        }
        if ($role === 'mekanik') {
            $summary = [
                'active_maintenance' => Maintenance::whereIn('status', ['scheduled', 'in_progress'])->count(),
                'units_in_service' => Unit::where('status', 'terkunci_servis')->count(),
            ];
        }

        return response()->json(['data' => ['business_date' => now(config('company.timezone'))->toDateString(), 'role' => $role, 'metrics' => $summary]]);
    }
}
