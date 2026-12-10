<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceDetail extends Model
{
    protected $fillable = ['maintenance_id', 'kategori', 'nama_item', 'qty', 'harga_satuan', 'subtotal'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'harga_satuan' => 'decimal:2', 'subtotal' => 'decimal:2'];
    }

    public function maintenance(): BelongsTo
    {
        return $this->belongsTo(Maintenance::class);
    }
}
