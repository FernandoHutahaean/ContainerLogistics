<?php

namespace Database\Seeders;

use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class InvoiceSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@pjl.test')->firstOrFail();
        foreach ([
            ['DO-2026-0001', 'INV-2026-0001', '2750000.00', false],
            ['DO-2026-0002', 'INV-2026-0002', '1850000.00', true],
        ] as [$doNumber, $invoiceNumber, $total, $paid]) {
            $order = DeliveryOrder::query()->where('number', $doNumber)->firstOrFail();
            $issueDate = $order->order_date->toDateString();
            $invoice = Invoice::query()->firstOrCreate(['number' => $invoiceNumber], [
                'delivery_order_id' => $order->id,
                'customer_id' => $order->customer_id,
                'issue_date' => $issueDate,
                'due_date' => now()->addDays(30)->toDateString(),
                'status' => 'issued',
                'subtotal' => $total,
                'discount_amount' => '0.00',
                'tax_rate_bps' => 0,
                'tax_amount' => '0.00',
                'total' => $total,
                'issued_at' => $order->order_date,
                'created_by' => $admin->id,
                'nomor_invoice' => $invoiceNumber,
                'tanggal_terbit' => $issueDate,
                'jatuh_tempo' => now()->addDays(30)->toDateString(),
                'total_tagihan' => $total,
                'status_pembayaran' => $paid ? 'lunas' : 'belum_dibayar',
            ]);
            if (! $invoice->items()->exists()) {
                $invoice->items()->create([
                    'description' => 'Jasa pengiriman '.$order->number,
                    'quantity' => 1,
                    'unit_price' => $total,
                    'line_total' => $total,
                ]);
            }
            if ($paid) {
                Payment::query()->firstOrCreate(['reference' => 'DEMO-'.$invoiceNumber], [
                    'invoice_id' => $invoice->id,
                    'amount' => $total,
                    'paid_at' => $order->order_date->endOfDay(),
                    'method' => 'bank_transfer',
                    'idempotency_key' => (string) Str::uuid(),
                    'verified_by' => $admin->id,
                ]);
            }
        }
    }
}
