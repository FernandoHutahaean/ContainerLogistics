<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleIssueReport extends Model
{
    protected $fillable = [
        'unit_id',
        'driver_id',
        'category',
        'severity',
        'description',
        'photo_path',
        'status',
        'auto_lock_triggered',
        'handled_by',
        'resolved_at',
    ];

    protected $casts = [
        'auto_lock_triggered' => 'boolean',
        'resolved_at' => 'datetime',
    ];

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function handler(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by');
    }
}
