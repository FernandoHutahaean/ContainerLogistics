<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DoPhoto extends Model
{
    protected $fillable = ['delivery_order_id', 'tahap_foto', 'file_path', 'latitude', 'longitude', 'uploaded_at', 'verified_by', 'verified_at', 'status_verifikasi', 'catatan_penolakan', 'jenis_bukti'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'uploaded_at' => 'immutable_datetime', 'verified_at' => 'immutable_datetime'];
    }

    public function deliveryOrder(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class);
    }

    public function verifiedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
