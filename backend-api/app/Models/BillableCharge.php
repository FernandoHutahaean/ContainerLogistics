<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillableCharge extends Model
{
    protected $fillable = ['delivery_order_id', 'trip_id', 'description', 'amount', 'approved_by', 'approved_at'];
    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'approved_at' => 'immutable_datetime'];
    }
}
