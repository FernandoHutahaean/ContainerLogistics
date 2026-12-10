<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Maintenance extends Model
{
    protected $fillable = [
        'unit_id', 'number', 'type', 'scheduled_start_at', 'scheduled_end_at', 'actual_start_at', 'actual_end_at',
        'complaint', 'status', 'estimated_cost', 'actual_cost', 'odometer_km', 'next_due_date',
        'next_due_odometer_km', 'release_check_passed', 'version', 'created_by', 'kode_servis', 'mekanik_id',
        'tanggal_masuk', 'tanggal_selesai', 'keluhan_kerusakan', 'total_biaya', 'status_mobile',
    ];

    protected function casts(): array
    {
        return [
            'scheduled_start_at' => 'immutable_datetime',
            'scheduled_end_at' => 'immutable_datetime',
            'actual_start_at' => 'immutable_datetime',
            'actual_end_at' => 'immutable_datetime',
            'estimated_cost' => 'decimal:2',
            'actual_cost' => 'decimal:2',
            'release_check_passed' => 'boolean',
            'next_due_date' => 'date',
            'tanggal_masuk' => 'date',
            'tanggal_selesai' => 'date',
            'total_biaya' => 'decimal:2',
        ];
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(MaintenanceItem::class);
    }

    public function details(): HasMany
    {
        return $this->hasMany(MaintenanceDetail::class);
    }
}
