<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Trip;
use App\Services\InvoiceService;
use App\Support\ApiException;
use App\Support\Idempotency;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use App\Support\Audit;

class InvoiceController extends Controller
{
    public function billableSources(Request $request)
    {
        Gate::authorize('viewAny', Invoice::class);
        $input = $request->validate([
            'delivery_order_id' => ['nullable', 'integer', 'exists:delivery_orders,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $rows = Trip::query()
            ->with(['deliveryOrderItem.deliveryOrder.customer', 'deliveryOrderItem.deliveryOrder.photos'])
            ->where('status', 'completed')
            ->whereHas('proofs', fn ($query) => $query->where('kind', 'pod')->where('state', 'ready')->whereNotNull('recipient_name'))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('billing_source_claims')
                ->whereColumn('billing_source_claims.source_id', 'trips.id')->where('billing_source_claims.source_type', 'trip'))
            ->when($input['delivery_order_id'] ?? null, fn ($query, $id) => $query->whereHas('deliveryOrderItem', fn ($item) => $item->where('delivery_order_id', $id)))
            ->orderByDesc('completed_at')->paginate($input['per_page'] ?? 100);

        return response()->json([
            'data' => $rows->getCollection()->map(fn (Trip $trip) => [
                'id' => $trip->id,
                'number' => $trip->number,
                'completed_at' => $trip->completed_at?->toISOString(),
                'delivery_order' => [
                    'id' => $trip->deliveryOrderItem->deliveryOrder->id,
                    'number' => $trip->deliveryOrderItem->deliveryOrder->number,
                ],
                'customer' => ['name' => $trip->deliveryOrderItem->deliveryOrder->customer->name],
                'photo_verification_complete' => $trip->deliveryOrderItem->deliveryOrder->photos
                    ->where('status_verifikasi', 'terverifikasi')->pluck('tahap_foto')->unique()->count() === 3,
                'description' => sprintf('Jasa trucking %s - %s (%s)', $trip->number, $trip->deliveryOrderItem->cargo_type, $trip->deliveryOrderItem->container_size),
                'amount' => $trip->deliveryOrderItem->unit_price,
            ]),
            'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()],
        ]);
    }

    public function index(Request $request, InvoiceService $service)
    {
        Gate::authorize('viewAny', Invoice::class);
        $input = $request->validate(['status' => ['nullable', 'in:draft,issued,void'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $rows = Invoice::with(['deliveryOrder.customer', 'items', 'payments'])->when($input['status'] ?? null, fn ($query, $status) => $query->where('status', $status))->latest()->paginate($input['per_page'] ?? 25);
        $summaryOnly = $request->user()->role === 'admin';
        return response()->json(['data' => $rows->getCollection()->map(function ($invoice) use ($service, $summaryOnly) {
            $presented = $this->present($invoice, $service);
            if ($summaryOnly) {
                unset($presented['billing_snapshot'], $presented['items'], $presented['payments']);
            }
            return $presented;
        }), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'total' => $rows->total()]]);
    }

    public function store(Request $request, InvoiceService $service, Idempotency $idempotency)
    {
        Gate::authorize('create', Invoice::class);
        $input = $request->validate([
            'delivery_order_id' => ['required', 'integer', 'exists:delivery_orders,id'], 'trip_ids' => ['required', 'array', 'min:1', 'max:100'],
            'trip_ids.*' => ['required', 'integer', 'distinct', 'exists:trips,id'], 'billable_charge_ids' => ['nullable', 'array', 'max:100'],
            'billable_charge_ids.*' => ['required', 'integer', 'distinct', 'exists:billable_charges,id'],
            'due_date' => ['required', 'date_format:Y-m-d'], 'discount_amount' => ['nullable', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
            'tax_rate_bps' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);
        $key = $this->key($request);
        [$status, $body] = $idempotency->run($request->user(), 'invoice.create', $key, $input, function () use ($request, $service, $input) {
            return [201, ['data' => $this->present($service->createDraft($request->user(), $input), $service)]];
        });
        return response()->json($body, $status);
    }

    public function show(Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('view', $invoice);
        return response()->json(['data' => $this->present($invoice->load(['deliveryOrder.customer', 'items', 'payments']), $service)]);
    }

    public function update(Request $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('update', $invoice);
        $input = $request->validate([
            'version' => ['required', 'integer', 'min:1'], 'due_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'discount_amount' => ['sometimes', 'required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/'],
            'tax_rate_bps' => ['sometimes', 'required', 'integer', 'min:0', 'max:10000'],
        ]);
        return response()->json(['data' => $this->present($service->updateDraft($request->user(), $invoice, $input), $service)]);
    }

    public function destroy(Request $request, Invoice $invoice, InvoiceService $service, Audit $audit)
    {
        Gate::authorize('delete', $invoice);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $invoice, $service, $audit, $input) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $input['version']) throw new ApiException('Invoice berubah. Muat ulang.', 'STALE_VERSION');
            if ($locked->status !== 'draft' || $locked->payments()->exists()) {
                throw new ApiException('Hanya draft invoice tanpa pembayaran dapat dihapus.', 'INVOICE_NOT_DELETABLE', 409);
            }
            $audit->record($request->user(), 'invoice.deleted', 'invoice', $locked->id, null, ['status' => $locked->status]);
            $locked->items()->delete();
            $locked->payments()->delete();
            DB::table('billing_source_claims')->where('invoice_id', $locked->id)->delete();
            $locked->delete();
        }, 3);

        return response()->noContent();
    }

    public function issue(Request $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('update', $invoice);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1']]);
        return response()->json(['data' => $this->present($service->issue($request->user(), $invoice, $input['version']), $service)]);
    }

    public function void(Request $request, Invoice $invoice, InvoiceService $service)
    {
        Gate::authorize('update', $invoice);
        $input = $request->validate(['version' => ['required', 'integer', 'min:1'], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        return response()->json(['data' => $this->present($service->void($request->user(), $invoice, $input['version'], $input['reason']), $service)]);
    }

    public function payment(Request $request, Invoice $invoice, InvoiceService $service, Idempotency $idempotency)
    {
        Gate::authorize('update', $invoice);
        $input = $request->validate([
            'amount' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/', 'gt:0'],
            'paid_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toISOString()],
            'method' => ['required', 'in:bank_transfer,cash,cheque,other'], 'reference' => ['nullable', 'string', 'max:120'],
        ]);
        $key = $this->key($request);
        [$status, $body] = $idempotency->run($request->user(), 'invoice.payment.'.$invoice->id, $key, $input, function () use ($request, $invoice, $service, $key, $input) {
            $payment = $service->recordPayment($request->user(), $invoice, $key, $input);
            $updated = $invoice->fresh(['deliveryOrder.customer', 'items', 'payments']);
            return [201, ['data' => ['payment' => ['id' => $payment->id, 'amount' => $payment->amount, 'paid_at' => $payment->paid_at->toISOString(), 'method' => $payment->method], 'invoice' => $this->present($updated, $service)]]];
        });
        return response()->json($body, $status);
    }

    public function reversePayment(Request $request, Payment $payment, InvoiceService $service, Idempotency $idempotency)
    {
        Gate::authorize('update', $payment->invoice);
        $input = $request->validate(['amount' => ['required', 'string', 'regex:/^\d{1,14}(\.\d{1,2})?$/', 'gt:0'], 'reason' => ['required', 'string', 'min:3', 'max:2000']]);
        $key = $this->key($request);
        [$status, $body] = $idempotency->run($request->user(), 'payment.reversal.'.$payment->id, $key, $input, function () use ($request, $payment, $service, $key, $input) {
            $reversal = $service->reversePayment($request->user(), $payment, $key, $input);
            $invoice = Invoice::with(['deliveryOrder.customer', 'items', 'payments'])->findOrFail($payment->invoice_id);
            return [201, ['data' => ['reversal' => ['id' => $reversal->id, 'amount' => $reversal->amount, 'reason' => $reversal->reason], 'invoice' => $this->present($invoice, $service)]]];
        });
        return response()->json($body, $status);
    }

    public function pdf(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);
        abort_unless($invoice->status === 'issued' && $invoice->billing_snapshot, 404);
        $logo = public_path('images/logo-pjl.png');
        return Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'snapshot' => $invoice->billing_snapshot,
            'logoPath' => is_file($logo) ? $logo : null,
        ])
            ->setPaper('a4')->download($invoice->number.'.pdf');
    }

    private function key(Request $request): string
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key)) throw new ApiException('Header Idempotency-Key wajib berupa UUID.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        return $key;
    }

    private function present(Invoice $invoice, InvoiceService $service): array
    {
        $totals = $service->paymentTotals($invoice);
        return [
            'id' => $invoice->id, 'number' => $invoice->number, 'status' => $invoice->status,
            'payment_status' => $invoice->status === 'issued' ? $totals['payment_status'] : null,
            'is_overdue' => $invoice->status === 'issued' && $totals['outstanding']->isGreaterThan(0) && $invoice->due_date->lt(now(config('company.timezone'))->startOfDay()),
            'version' => $invoice->version, 'delivery_order' => ['id' => $invoice->deliveryOrder->id, 'number' => $invoice->deliveryOrder->number],
            'customer' => ['name' => $invoice->deliveryOrder->customer->name], 'issue_date' => $invoice->issue_date?->toDateString(),
            'due_date' => $invoice->due_date->toDateString(), 'subtotal' => $invoice->subtotal, 'discount_amount' => $invoice->discount_amount,
            'tax_rate_bps' => $invoice->tax_rate_bps, 'tax_amount' => $invoice->tax_amount, 'total' => $invoice->total,
            'paid_amount' => $totals['paid_amount']->__toString(), 'outstanding' => $totals['outstanding']->__toString(),
            'billing_snapshot' => $invoice->billing_snapshot,
            'items' => $invoice->items->map(fn ($item) => ['id' => $item->id, 'description' => $item->description, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price, 'line_total' => $item->line_total]),
            'payments' => $invoice->payments->map(fn ($payment) => ['id' => $payment->id, 'amount' => $payment->amount, 'paid_at' => $payment->paid_at->toISOString(), 'method' => $payment->method, 'reference' => $payment->reference]),
        ];
    }
}
