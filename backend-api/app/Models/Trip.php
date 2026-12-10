<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Trip extends Model
{
    protected $fillable = [
        'delivery_order_item_id', 'number', 'unit_id', 'driver_id', 'container_id', 'planned_start_at',
        'planned_end_at', 'status', 'version', 'assignment_version', 'accepted_at', 'started_at', 'arrived_at',
        'completed_at', 'closed_at', 'close_reason', 'container_number_confirmed_at', 'created_by',
        'no_surat_jalan_pjl', 'file_sj_pjl_pdf', 'status_sj_pjl',
    ];

    protected function casts(): array
    {
        return [
            'planned_start_at' => 'immutable_datetime', 'planned_end_at' => 'immutable_datetime',
            'accepted_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime',
            'arrived_at' => 'immutable_datetime', 'completed_at' => 'immutable_datetime', 'closed_at' => 'immutable_datetime',
            'container_number_confirmed_at' => 'immutable_datetime',
        ];
    }

    public function deliveryOrderItem(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrderItem::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function container(): BelongsTo
    {
        return $this->belongsTo(Container::class);
    }

    public function histories(): HasMany
    {
        return $this->hasMany(TripStatusHistory::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(TripEvent::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(TripLocation::class);
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(TripProof::class);
    }
}
