<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Services\InvoiceService;
use App\Support\ApiException;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function operations(Request $request): StreamedResponse|\Illuminate\Http\JsonResponse
    {
        [$fromDate, $toDate] = $this->period($request);
        $timezone = config('company.timezone');
        $from = CarbonImmutable::parse($fromDate, $timezone)->startOfDay()->utc();
        $to = CarbonImmutable::parse($toDate, $timezone)->endOfDay()->utc();

        $trips = Trip::query()->with([
            'deliveryOrderItem.deliveryOrder.customer', 'driver.user', 'unit', 'container', 'locations',
        ])->whereBetween('planned_start_at', [$from, $to])
            ->when($request->input('status'), fn ($query, $status) => $query->where('status', $status))
            ->orderBy('planned_start_at')->get();

        $rows = $trips->map(function (Trip $trip) {
            $location = $trip->locations->sortByDesc('recorded_at')->first();
            return [
                'trip_number' => $trip->number,
                'delivery_order' => $trip->deliveryOrderItem->deliveryOrder->number,
                'customer' => $trip->deliveryOrderItem->deliveryOrder->customer->name,
                'status' => $trip->status,
                'driver' => $trip->driver->user->name,
                'truck' => $trip->unit->license_plate,
                'container' => $trip->container->number,
                'origin' => $trip->deliveryOrderItem->deliveryOrder->origin_name,
                'destination' => $trip->deliveryOrderItem->deliveryOrder->destination_name,
                'planned_start_at' => $trip->planned_start_at?->toISOString(),
                'completed_at' => $trip->completed_at?->toISOString(),
                'last_location_at' => $location?->recorded_at?->toISOString(),
            ];
        })->values();

        $orders = DeliveryOrder::query()->whereBetween('order_date', [$fromDate, $toDate]);
        $metrics = [
            'active_delivery_orders' => (clone $orders)->whereIn('status', ['confirmed', 'in_progress'])->count(),
            'trip_count' => $trips->count(),
            'completed_trips' => $trips->where('status', 'completed')->count(),
            'required_containers' => (int) (clone $orders)->with('items')->get()->sum(fn ($order) => $order->items->sum('quantity')),
            'maintenance_actual_cost' => (string) Maintenance::query()->where('status', 'completed')
                ->whereBetween('actual_end_at', [$from, $to])->sum('actual_cost'),
        ];

        if ($request->query('format') === 'csv') {
            return $this->csv('laporan-operasional.csv', [
                ['Periode', $fromDate.' - '.$toDate, 'Zona', $timezone],
                ['Perjalanan', 'DO', 'Customer', 'Status', 'Supir', 'Truk', 'Kontainer', 'Asal', 'Tujuan', 'Mulai rencana', 'Selesai', 'Lokasi terakhir'],
                ...$rows->map(fn ($row) => array_values($row))->all(),
            ]);
        }

        return response()->json(['data' => [
            'period' => ['from' => $fromDate, 'to' => $toDate, 'timezone' => $timezone],
            'metrics' => $metrics, 'trips' => $rows,
        ]]);
    }

    public function receivables(Request $request, InvoiceService $service): StreamedResponse|\Illuminate\Http\JsonResponse
    {
        [$fromDate, $toDate] = $this->period($request);
        $today = CarbonImmutable::now(config('company.timezone'))->startOfDay();
        $invoices = Invoice::query()->with(['deliveryOrder.customer', 'payments.reversals'])
            ->where('status', 'issued')->whereBetween('issue_date', [$fromDate, $toDate])->orderBy('due_date')->get();
        $aging = array_fill_keys(['not_due', 'days_1_30', 'days_31_60', 'days_61_90', 'over_90_days'], BigDecimal::zero());
        $rows = $invoices->map(function (Invoice $invoice) use ($service, $today, &$aging) {
            $totals = $service->paymentTotals($invoice);
            $dueDate = CarbonImmutable::parse($invoice->due_date->toDateString(), config('company.timezone'))->startOfDay();
            $daysOverdue = $dueDate->lessThan($today) ? (int) $dueDate->diffInDays($today, true) : 0;
            $bucket = $daysOverdue <= 0 ? 'not_due' : match (true) {
                $daysOverdue <= 30 => 'days_1_30',
                $daysOverdue <= 60 => 'days_31_60',
                $daysOverdue <= 90 => 'days_61_90',
                default => 'over_90_days',
            };
            $aging[$bucket] = $aging[$bucket]->plus($totals['outstanding']);

            return [
                'invoice_number' => $invoice->number,
                'customer' => $invoice->deliveryOrder->customer->name,
                'delivery_order' => $invoice->deliveryOrder->number,
                'issue_date' => $invoice->issue_date?->toDateString(),
                'due_date' => $invoice->due_date->toDateString(),
                'total' => $invoice->total,
                'paid_amount' => $totals['paid_amount']->__toString(),
                'outstanding' => $totals['outstanding']->__toString(),
                'aging_bucket' => $bucket,
            ];
        })->values();
        $aging = array_map(fn (BigDecimal $amount) => $amount->toScale(2, RoundingMode::HALF_UP)->__toString(), $aging);

        if ($request->query('format') === 'csv') {
            return $this->csv('laporan-piutang.csv', [
                ['Periode terbit', $fromDate.' - '.$toDate, 'Zona', config('company.timezone')],
                ['Invoice', 'Customer', 'DO', 'Tanggal terbit', 'Jatuh tempo', 'Total', 'Dibayar', 'Outstanding', 'Aging'],
                ...$rows->map(fn ($row) => array_values($row))->all(),
                [], ['Aging', 'Outstanding'], ...array_map(fn ($key, $value) => [$key, $value], array_keys($aging), array_values($aging)),
            ]);
        }

        return response()->json(['data' => [
            'period' => ['from' => $fromDate, 'to' => $toDate, 'timezone' => config('company.timezone')],
            'aging' => $aging, 'invoices' => $rows,
        ]]);
    }

    private function period(Request $request): array
    {
        $input = $request->validate([
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['nullable', 'in:assigned,accepted,in_transit,arrived,completed,cancelled,failed'],
            'format' => ['nullable', 'in:json,csv'],
        ]);
        $today = CarbonImmutable::now(config('company.timezone'));
        $from = $input['date_from'] ?? $today->startOfMonth()->toDateString();
        $to = $input['date_to'] ?? $today->toDateString();
        if (CarbonImmutable::parse($from)->greaterThan(CarbonImmutable::parse($to))) {
            throw new ApiException('Tanggal awal harus sebelum atau sama dengan tanggal akhir.', 'INVALID_REPORT_PERIOD', 422);
        }
        if (CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) > 366) {
            throw new ApiException('Rentang laporan maksimal 366 hari.', 'REPORT_PERIOD_TOO_LONG', 422);
        }

        return [$from, $to];
    }

    private function csv(string $filename, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, chr(239).chr(187).chr(191));
            foreach ($rows as $row) {
                fputcsv($output, array_map($this->safeCsvCell(...), $row));
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safeCsvCell(mixed $value): string
    {
        $cell = (string) ($value ?? '');
        if (preg_match('/^\s*[=+\-@]/u', $cell)) {
            return chr(39).$cell;
        }
        return $cell;
    }
}
