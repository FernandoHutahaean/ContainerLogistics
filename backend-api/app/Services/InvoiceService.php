<?php

namespace App\Services;

use App\Models\BillableCharge;
use App\Models\BillingSourceClaim;
use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentReversal;
use App\Models\Trip;
use App\Models\User;
use App\Support\ApiException;
use App\Support\Audit;
use App\Support\DocumentNumber;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class InvoiceService
{
    public function __construct(private DocumentNumber $numbers, private Audit $audit) {}

    public function createDraft(User $actor, array $input): Invoice
    {
        return DB::transaction(function () use ($actor, $input) {
            $order = DeliveryOrder::whereKey($input['delivery_order_id'])->lockForUpdate()->firstOrFail();
            $tripIds = collect($input['trip_ids'])->unique()->values();
            if ($tripIds->count() !== count($input['trip_ids'])) throw new ApiException('Perjalanan duplikat pada invoice.', 'DUPLICATE_BILLING_SOURCE', 422);
            $trips = Trip::whereIn('id', $tripIds)->whereHas('deliveryOrderItem', fn ($query) => $query->where('delivery_order_id', $order->id))
                ->with(['deliveryOrderItem', 'proofs'])->orderBy('id')->lockForUpdate()->get();
            if ($trips->count() !== $tripIds->count()) throw new ApiException('Semua perjalanan harus berasal dari DO yang dipilih.', 'INVALID_BILLING_SOURCE', 422);
            foreach ($trips as $trip) {
                if ($trip->status !== 'completed' || ! $trip->proofs->contains(fn ($proof) => $proof->kind === 'pod' && $proof->state === 'ready' && filled($proof->recipient_name))) {
                    throw new ApiException('Invoice hanya dapat memakai perjalanan selesai dengan POD yang valid.', 'TRIP_NOT_BILLABLE');
                }
                if (BillingSourceClaim::where('source_type', 'trip')->where('source_id', $trip->id)->exists()) {
                    throw new ApiException('Perjalanan sudah diklaim invoice lain.', 'BILLING_SOURCE_ALREADY_CLAIMED');
                }
            }
            $chargeIds = collect($input['billable_charge_ids'] ?? [])->unique()->values();
            if ($chargeIds->count() !== count($input['billable_charge_ids'] ?? [])) throw new ApiException('Biaya tambahan duplikat.', 'DUPLICATE_BILLING_SOURCE', 422);
            $charges = collect();
            if ($chargeIds->isNotEmpty()) {
                $charges = BillableCharge::whereIn('id', $chargeIds)->where('delivery_order_id', $order->id)->whereNotNull('approved_at')->orderBy('id')->lockForUpdate()->get();
                if ($charges->count() !== $chargeIds->count()) throw new ApiException('Biaya tambahan tidak ditemukan atau belum disetujui.', 'INVALID_BILLING_SOURCE', 422);
                foreach ($charges as $charge) {
                    if (BillingSourceClaim::where('source_type', 'billable_charge')->where('source_id', $charge->id)->exists()) {
                        throw new ApiException('Biaya tambahan sudah diklaim invoice lain.', 'BILLING_SOURCE_ALREADY_CLAIMED');
                    }
                }
            }
            $invoice = Invoice::create([
                'delivery_order_id' => $order->id, 'due_date' => $input['due_date'], 'status' => 'draft',
                'discount_amount' => $input['discount_amount'] ?? '0.00', 'tax_rate_bps' => $input['tax_rate_bps'] ?? 0,
                'created_by' => $actor->id,
                'customer_id' => $order->customer_id, 'jatuh_tempo' => $input['due_date'],
                'total_tagihan' => '0.00', 'status_pembayaran' => 'belum_dibayar',
            ]);
            foreach ($trips as $trip) {
                $item = $trip->deliveryOrderItem;
                $description = sprintf('Jasa trucking %s - %s (%s)', $trip->number, $item->cargo_type, $item->container_size);
                $invoice->items()->create(['trip_id' => $trip->id, 'description' => $description, 'quantity' => '1.00', 'unit_price' => $item->unit_price, 'line_total' => $item->unit_price]);
                BillingSourceClaim::create(['source_type' => 'trip', 'source_id' => $trip->id, 'invoice_id' => $invoice->id]);
            }
            foreach ($charges as $charge) {
                $invoice->items()->create(['billable_charge_id' => $charge->id, 'description' => $charge->description, 'quantity' => '1.00', 'unit_price' => $charge->amount, 'line_total' => $charge->amount]);
                BillingSourceClaim::create(['source_type' => 'billable_charge', 'source_id' => $charge->id, 'invoice_id' => $invoice->id]);
            }
            $this->recalculate($invoice);
            $this->audit->record($actor, 'invoice.draft_created', 'invoice', $invoice->id, ['delivery_order_id' => $order->id, 'item_count' => $invoice->items()->count()]);
            return $invoice->fresh(['deliveryOrder.customer', 'items', 'payments']);
        }, 3);
    }

    public function updateDraft(User $actor, Invoice $invoice, array $input): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $input) {
            DeliveryOrder::whereKey($invoice->delivery_order_id)->lockForUpdate()->firstOrFail();
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $input['version']) throw new ApiException('Invoice berubah. Muat ulang.', 'STALE_VERSION');
            if ($locked->status !== 'draft') throw new ApiException('Hanya invoice draft yang dapat diubah.', 'INVOICE_NOT_EDITABLE');
            $locked->fill(collect($input)->except('version')->all());
            $locked->jatuh_tempo = $locked->due_date;
            $locked->version++;
            $locked->save();
            $this->recalculate($locked);
            $this->audit->record($actor, 'invoice.draft_updated', 'invoice', $locked->id, ['version' => $locked->version]);
            return $locked->fresh(['deliveryOrder.customer', 'items', 'payments']);
        }, 3);
    }

    public function issue(User $actor, Invoice $invoice, int $version): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $version) {
            $order = DeliveryOrder::with('customer')->whereKey($invoice->delivery_order_id)->lockForUpdate()->firstOrFail();
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $version) throw new ApiException('Invoice berubah. Muat ulang.', 'STALE_VERSION');
            if ($locked->status !== 'draft' || ! $locked->items()->exists()) throw new ApiException('Invoice draft wajib memiliki sumber biaya sebelum diterbitkan.', 'INVOICE_NOT_ISSUABLE');
            if (CarbonImmutable::parse($locked->due_date)->lt(CarbonImmutable::now(config('company.timezone'))->startOfDay())) {
                throw new ApiException('Tanggal jatuh tempo tidak boleh sebelum tanggal bisnis hari ini.', 'INVALID_DUE_DATE', 422);
            }
            $this->recalculate($locked);
            $snapshot = [
                'company_name' => config('company.name'),
                'customer' => ['name' => $order->customer->name, 'billing_address' => $order->customer->billing_address, 'tax_number' => $order->customer->tax_number],
                'delivery_order_number' => $order->number, 'invoice_number' => $this->numbers->next('INV'),
                'issue_date' => now(config('company.timezone'))->toDateString(),
                'due_date' => CarbonImmutable::parse($locked->due_date)->toDateString(), 'currency' => config('company.currency'),
                'subtotal' => $locked->subtotal, 'discount_amount' => $locked->discount_amount,
                'tax_rate_bps' => $locked->tax_rate_bps, 'tax_amount' => $locked->tax_amount, 'total' => $locked->total,
                'items' => $locked->items()->get()->map(fn ($item) => ['description' => $item->description, 'quantity' => $item->quantity, 'unit_price' => $item->unit_price, 'line_total' => $item->line_total])->all(),
            ];
            $locked->update([
                'status' => 'issued', 'number' => $snapshot['invoice_number'], 'issue_date' => $snapshot['issue_date'],
                'issued_at' => now(), 'billing_snapshot' => $snapshot, 'version' => $locked->version + 1,
                'nomor_invoice' => $snapshot['invoice_number'], 'tanggal_terbit' => $snapshot['issue_date'],
                'jatuh_tempo' => $snapshot['due_date'], 'status_pembayaran' => 'belum_dibayar',
            ]);
            $this->audit->record($actor, 'invoice.issued', 'invoice', $locked->id, ['number' => $locked->number, 'total' => $locked->total]);
            return $locked->fresh(['deliveryOrder.customer', 'items', 'payments']);
        }, 3);
    }

    public function void(User $actor, Invoice $invoice, int $version, string $reason): Invoice
    {
        return DB::transaction(function () use ($actor, $invoice, $version, $reason) {
            DeliveryOrder::whereKey($invoice->delivery_order_id)->lockForUpdate()->firstOrFail();
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->version !== $version) throw new ApiException('Invoice berubah. Muat ulang.', 'STALE_VERSION');
            if (! in_array($locked->status, ['draft', 'issued'], true)) throw new ApiException('Invoice sudah tidak dapat di-void.', 'INVOICE_NOT_VOIDABLE');
            if ($locked->payments()->exists()) {
                $paid = BigDecimal::of((string) $locked->payments()->sum('amount'));
                $reversed = BigDecimal::of((string) DB::table('payment_reversals')->join('payments', 'payments.id', '=', 'payment_reversals.payment_id')->where('payments.invoice_id', $locked->id)->sum('payment_reversals.amount'));
                if ($paid->minus($reversed)->isGreaterThan(BigDecimal::zero())) throw new ApiException('Reversal seluruh pembayaran neto sebelum void invoice.', 'INVOICE_HAS_NET_PAYMENTS');
            }
            $locked->update(['status' => 'void', 'void_reason' => $reason, 'version' => $locked->version + 1]);
            BillingSourceClaim::where('invoice_id', $locked->id)->delete();
            $this->audit->record($actor, 'invoice.voided', 'invoice', $locked->id, ['status' => 'void'], null, $reason);
            return $locked->fresh(['deliveryOrder.customer', 'items', 'payments']);
        }, 3);
    }

    public function recordPayment(User $actor, Invoice $invoice, string $key, array $input): Payment
    {
        return DB::transaction(function () use ($actor, $invoice, $key, $input) {
            $locked = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'issued') throw new ApiException('Pembayaran hanya dapat dicatat untuk invoice terbit.', 'INVOICE_NOT_PAYABLE');
            $totals = $this->paymentTotals($locked);
            $amount = BigDecimal::of($input['amount']);
            if ($amount->isGreaterThan($totals['outstanding'])) throw new ApiException('Pembayaran melebihi sisa tagihan.', 'PAYMENT_EXCEEDS_OUTSTANDING', 422);
            if (! empty($input['reference']) && Payment::where('reference', $input['reference'])->exists()) throw new ApiException('Referensi pembayaran sudah pernah dicatat.', 'PAYMENT_REFERENCE_DUPLICATE', 422);
            $payment = Payment::create([
                'invoice_id' => $locked->id, 'amount' => $amount->toScale(2, RoundingMode::UNNECESSARY)->__toString(),
                'paid_at' => CarbonImmutable::parse($input['paid_at'])->utc(), 'method' => $input['method'],
                'reference' => $input['reference'] ?? null, 'idempotency_key' => $key, 'verified_by' => $actor->id,
            ]);
            $this->audit->record($actor, 'payment.recorded', 'payment', $payment->id, ['invoice_id' => $locked->id, 'amount' => $payment->amount]);
            $locked->update(['status_pembayaran' => $this->paymentTotals($locked)['payment_status'] === 'paid' ? 'lunas' : 'belum_dibayar']);
            return $payment;
        }, 3);
    }

    public function reversePayment(User $actor, Payment $payment, string $key, array $input): PaymentReversal
    {
        return DB::transaction(function () use ($actor, $payment, $key, $input) {
            $reference = Payment::findOrFail($payment->id);
            $invoice = Invoice::whereKey($reference->invoice_id)->lockForUpdate()->firstOrFail();
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $reversed = BigDecimal::of((string) $locked->reversals()->sum('amount'));
            $remaining = BigDecimal::of($locked->amount)->minus($reversed);
            $amount = BigDecimal::of($input['amount']);
            if ($amount->isGreaterThan($remaining)) throw new ApiException('Reversal melebihi pembayaran yang belum dibalik.', 'REVERSAL_EXCEEDS_PAYMENT', 422);
            $record = PaymentReversal::create([
                'payment_id' => $locked->id, 'amount' => $amount->toScale(2, RoundingMode::UNNECESSARY)->__toString(),
                'reason' => $input['reason'], 'reversed_by' => $actor->id, 'reversed_at' => now(), 'idempotency_key' => $key,
            ]);
            $invoice->update(['status_pembayaran' => $this->paymentTotals($invoice)['payment_status'] === 'paid' ? 'lunas' : 'belum_dibayar']);
            $this->audit->record($actor, 'payment.reversed', 'payment', $locked->id, ['reversal_id' => $record->id, 'amount' => $record->amount], null, $input['reason']);
            return $record;
        }, 3);
    }

    public function paymentTotals(Invoice $invoice): array
    {
        $paid = BigDecimal::of((string) $invoice->payments()->sum('amount'));
        $reversed = BigDecimal::of((string) DB::table('payment_reversals')->join('payments', 'payments.id', '=', 'payment_reversals.payment_id')->where('payments.invoice_id', $invoice->id)->sum('payment_reversals.amount'));
        $net = $paid->minus($reversed);
        $total = BigDecimal::of($invoice->total);
        return [
            'paid_amount' => $net->toScale(2, RoundingMode::HALF_UP),
            'outstanding' => $total->minus($net)->toScale(2, RoundingMode::HALF_UP),
            'payment_status' => $net->isZero() ? 'unpaid' : ($net->isGreaterThanOrEqualTo($total) ? 'paid' : 'partially_paid'),
        ];
    }

    public function recalculate(Invoice $invoice): void
    {
        $subtotal = BigDecimal::zero();
        foreach ($invoice->items()->get() as $item) {
            $line = BigDecimal::of($item->quantity)->multipliedBy($item->unit_price)->toScale(2, RoundingMode::HALF_UP);
            $item->update(['line_total' => $line->__toString()]);
            $subtotal = $subtotal->plus($line);
        }
        $discount = BigDecimal::of($invoice->discount_amount ?: '0');
        if ($discount->isGreaterThan($subtotal)) throw new ApiException('Diskon tidak boleh melebihi subtotal.', 'DISCOUNT_EXCEEDS_SUBTOTAL', 422);
        $taxable = $subtotal->minus($discount);
        $tax = $taxable->multipliedBy((string) $invoice->tax_rate_bps)->dividedBy('10000', 2, RoundingMode::HALF_UP);
        $total = $taxable->plus($tax);
        $invoice->update([
            'subtotal' => $subtotal->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'discount_amount' => $discount->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'tax_amount' => $tax->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'total' => $total->toScale(2, RoundingMode::HALF_UP)->__toString(),
            'total_tagihan' => $total->toScale(2, RoundingMode::HALF_UP)->__toString(),
        ]);
    }
}
