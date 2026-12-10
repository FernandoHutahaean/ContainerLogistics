<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoCheckpoint extends Model
{
    protected $fillable = [
        'delivery_order_id', 'kode_checkpoint', 'lokasi', 'latitude', 'longitude',
        'accuracy_m', 'is_mock_location', 'proof_photo_path', 'notes', 'checked_in_at', 'synced_at', 'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'accuracy_m' => 'decimal:2',
            'is_mock_location' => 'boolean',
            'checked_in_at' => 'immutable_datetime',
            'synced_at' => 'immutable_datetime',
        ];
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
