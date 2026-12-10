<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;

class InvoicePdfController extends Controller
{
    public function show(Invoice $invoice)
    {
        Gate::authorize('view', $invoice);
        abort_unless($invoice->status === 'issued', 404);

        $invoice->loadMissing(['customer', 'deliveryOrder.customer', 'items']);
        $snapshot = $invoice->billing_snapshot ?: $this->legacySnapshot($invoice);

        $svgLogo = public_path('images/pjl-logo.svg');
        $pngLogo = public_path('images/logo-pjl.png');
        $logoDataUri = is_file($svgLogo)
            ? 'data:image/svg+xml;base64,'.base64_encode((string) file_get_contents($svgLogo))
            : null;
        $pdf = Pdf::loadView('invoices.pdf', [
            'invoice' => $invoice,
            'snapshot' => $snapshot,
            'logoPath' => is_file($pngLogo) ? $pngLogo : null,
            'logoDataUri' => $logoDataUri,
        ])->setPaper('a4');

        return $pdf->stream($snapshot['invoice_number'].'.pdf');
    }

    private function legacySnapshot(Invoice $invoice): array
    {
        $order = $invoice->deliveryOrder;
        $customer = $invoice->customer ?: $order?->customer;
        $invoiceNumber = $invoice->number ?: $invoice->nomor_invoice ?: 'INV-'.$invoice->id;
        $issueDate = $invoice->issue_date ?: $invoice->tanggal_terbit ?: $invoice->issued_at;
        $dueDate = $invoice->due_date ?: $invoice->jatuh_tempo;

        return [
            'company_name' => config('company.name'),
            'customer' => [
                'name' => $customer?->name ?: 'Customer tidak tersedia',
                'billing_address' => $customer?->billing_address ?: 'Alamat penagihan tidak tersedia',
                'tax_number' => $customer?->tax_number,
            ],
            'delivery_order_number' => $order?->number ?: $order?->nomor_do ?: '-',
            'invoice_number' => $invoiceNumber,
            'issue_date' => $issueDate ? Carbon::parse($issueDate)->toDateString() : '-',
            'due_date' => $dueDate ? Carbon::parse($dueDate)->toDateString() : '-',
            'currency' => config('company.currency', 'IDR'),
            'subtotal' => $invoice->subtotal ?: '0.00',
            'discount_amount' => $invoice->discount_amount ?: '0.00',
            'tax_rate_bps' => $invoice->tax_rate_bps ?: 0,
            'tax_amount' => $invoice->tax_amount ?: '0.00',
            'total' => $invoice->total ?: $invoice->total_tagihan ?: '0.00',
            'items' => $invoice->items->map(fn ($item) => [
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'line_total' => $item->line_total,
            ])->all(),
        ];
    }
}
