<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'delivery_order_id', 'number', 'issue_date', 'due_date', 'status', 'subtotal', 'discount_amount',
        'tax_rate_bps', 'tax_amount', 'total', 'billing_snapshot', 'issued_at', 'void_reason', 'version', 'created_by',
        'nomor_invoice', 'customer_id', 'tanggal_terbit', 'jatuh_tempo', 'total_tagihan', 'status_pembayaran',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2', 'discount_amount' => 'decimal:2', 'tax_amount' => 'decimal:2', 'total' => 'decimal:2',
            'billing_snapshot' => 'array', 'due_date' => 'date', 'issue_date' => 'date', 'tanggal_terbit' => 'date',
            'jatuh_tempo' => 'date', 'total_tagihan' => 'decimal:2',
        ];
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
