<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentReversal extends Model
{
    protected $fillable = ['payment_id', 'amount', 'reason', 'reversed_by', 'reversed_at', 'idempotency_key'];
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'reversed_at' => 'immutable_datetime'];
    }
}
