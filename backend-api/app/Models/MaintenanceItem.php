<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaintenanceItem extends Model
{
    protected $fillable = ['maintenance_id', 'work_description', 'spare_part_name', 'quantity', 'parts_unit_price', 'labor_cost', 'notes'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'parts_unit_price' => 'decimal:2', 'labor_cost' => 'decimal:2'];
    }

    public function maintenance(): BelongsTo
    {
        return $this->belongsTo(Maintenance::class);
    }
}
