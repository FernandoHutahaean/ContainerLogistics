<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $role = $request->user()->role;
        $isWorkshop = $request->routeIs('admin.workshop');

        return view('admin.dashboard', [
            'pageRole' => $role,
            'initialPage' => $isWorkshop ? 'workshop' : 'dashboard',
            'pageTitle' => $isWorkshop ? 'Ringkasan Bengkel' : 'Ringkasan Operasional',
            'pageKicker' => $isWorkshop ? 'PJL / WORKSHOP' : 'PJL / CONTROL CENTER',
            'pendingCount' => $role === 'super_admin'
                ? User::query()->where('status', 'pending')->whereIn('role', ['admin', 'mekanik', 'supir'])->count()
                : 0,
        ]);
    }

    public function data(Request $request)
    {
        $input = $request->validate(['period' => ['nullable', 'in:today,7d,30d']]);
        $period = $input['period'] ?? '7d';
        $timezone = config('company.timezone');
        $today = CarbonImmutable::now($timezone)->startOfDay();
        $from = match ($period) {
            'today' => $today,
            '30d' => $today->subDays(29),
            default => $today->subDays(6),
        };
        $to = $today->endOfDay();
        $dateFrom = $from->toDateString();
        $dateTo = $today->toDateString();
        $utcFrom = $from->utc();
        $utcTo = $to->utc();
        $role = $request->user()->role;

        $payload = [
            'role' => $role,
            'period' => $period,
            'business_date' => $today->toDateString(),
        ];

        if (in_array($role, ['super_admin', 'admin'], true)) {
            $orders = DeliveryOrder::query()->whereDate('order_date', '>=', $dateFrom)->whereDate('order_date', '<=', $dateTo);
            $trips = Trip::query()->whereBetween('planned_start_at', [$utcFrom, $utcTo]);
            $tripTotal = (clone $trips)->count();
            $completedTrips = (clone $trips)->where('status', 'completed')->count();

            $payload['metrics'] = [
                'orders_today' => DeliveryOrder::query()->whereDate('order_date', $today->toDateString())->count(),
                'trips_active' => Trip::query()->whereIn('status', ['in_transit', 'arrived'])->count(),
                'trips_waiting' => Trip::query()->whereIn('status', ['assigned', 'accepted'])->count(),
                'completion_rate' => $tripTotal > 0 ? (int) round(($completedTrips / $tripTotal) * 100) : 0,
                'active_orders' => DeliveryOrder::query()->whereIn('status', ['confirmed', 'in_progress'])->count(),
            ];
            $ordersByDate = (clone $orders)
                ->select('order_date', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('order_date')->pluck('aggregate', 'order_date');
            $paidInvoices = Invoice::query()->where('status_pembayaran', 'lunas')
                ->whereDate('tanggal_terbit', '>=', $dateFrom)->whereDate('tanggal_terbit', '<=', $dateTo)
                ->get(['tanggal_terbit', 'total_tagihan']);
            $revenueByDate = $paidInvoices->groupBy(fn (Invoice $invoice): string => $invoice->tanggal_terbit->toDateString())
                ->map(fn ($dailyInvoices): float => (float) $dailyInvoices->sum(fn (Invoice $invoice): float => (float) $invoice->total_tagihan));
            $chartPoints = [];
            for ($day = $from; $day->lte($today); $day = $day->addDay()) {
                $date = $day->toDateString();
                $chartPoints[] = [
                    'date' => $date,
                    'orders' => (int) ($ordersByDate[$date] ?? 0),
                    'paid_revenue' => (float) ($revenueByDate[$date] ?? 0),
                ];
            }

            $payload['revenue_chart'] = [
                'orders_total' => (int) (clone $orders)->count(),
                'paid_revenue_total' => (float) $paidInvoices->sum(fn (Invoice $invoice): float => (float) $invoice->total_tagihan),
                'points' => $chartPoints,
            ];
            $payload['fleet_status'] = Unit::query()->select('status', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('status')->pluck('aggregate', 'status');
            $payload['order_status'] = (clone $orders)
                ->select('status', DB::raw('COUNT(*) as aggregate'))
                ->groupBy('status')->pluck('aggregate', 'status');
            $payload['recent_orders'] = DeliveryOrder::query()->with('customer')
                ->latest('order_date')->latest('id')->limit(6)->get()
                ->map(fn (DeliveryOrder $order) => [
                    'number' => $order->nomor_do ?: $order->number,
                    'customer' => $order->customer?->name ?? 'Customer belum tersedia',
                    'destination' => $order->lokasi_tujuan ?: $order->destination_name,
                    'status' => $order->status,
                    'order_date' => $order->tanggal_muat?->toDateString() ?: $order->order_date?->toDateString(),
                ]);
            $payload['top_drivers'] = Driver::query()->with('user')
                ->withCount(['trips as completed_trip_count' => fn ($query) => $query
                    ->where('status', 'completed')->whereBetween('completed_at', [$utcFrom, $utcTo])])
                ->orderByDesc('completed_trip_count')->limit(5)->get()
                ->map(fn (Driver $driver) => [
                    'name' => $driver->user?->name ?? 'Supir',
                    'code' => $driver->employee_code,
                    'completed_trips' => $driver->completed_trip_count,
                    'photo' => $driver->foto_profil ? asset('storage/'.$driver->foto_profil) : null,
                ]);
            $payload['locked_orders'] = DeliveryOrder::query()->with(['customer', 'unit'])
                ->whereIn('status', ['confirmed', 'in_progress'])
                ->whereHas('unit', fn ($query) => $query->where('status', 'terkunci_servis'))
                ->latest('order_date')->limit(5)->get()
                ->map(fn (DeliveryOrder $order) => [
                    'number' => $order->nomor_do ?: $order->number,
                    'customer' => $order->customer?->name,
                    'unit' => $order->unit?->license_plate,
                ]);
        }

        if (in_array($role, ['super_admin', 'mekanik'], true)) {
            $monthStart = $today->startOfMonth()->utc();
            $monthEnd = $today->endOfMonth()->utc();
            $payload['workshop'] = [
                'units_in_service' => Unit::query()->where('status', 'terkunci_servis')->count(),
                'units_available' => Unit::query()->where('status', 'tersedia')->count(),
                'services_completed' => Maintenance::query()->where('status', 'completed')
                    ->whereBetween('actual_end_at', [$monthStart, $monthEnd])->count(),
                'service_cost' => (string) Maintenance::query()->where('status', 'completed')
                    ->whereBetween('actual_end_at', [$monthStart, $monthEnd])->sum('actual_cost'),
                'unit_status' => Unit::query()->select('status', DB::raw('COUNT(*) as aggregate'))
                    ->groupBy('status')->pluck('aggregate', 'status'),
                'recent_services' => Maintenance::query()->with('unit')->latest('scheduled_start_at')->limit(5)->get()
                    ->map(fn (Maintenance $maintenance) => [
                        'number' => $maintenance->number,
                        'unit' => $maintenance->unit?->license_plate,
                        'complaint' => $maintenance->complaint,
                        'status' => $maintenance->status,
                        'scheduled_at' => $maintenance->scheduled_start_at?->toISOString(),
                    ]),
            ];
        }

        if ($role === 'super_admin') {
            $payload['pending_accounts'] = User::query()->where('status', 'pending')
                ->whereIn('role', ['admin', 'mekanik', 'supir'])->count();
        }

        return response()->json(['data' => $payload]);
    }
}
