<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripStatusHistory extends Model
{
    protected $fillable = ['trip_id', 'from_status', 'to_status', 'actor_id', 'occurred_at', 'client_occurred_at', 'reason', 'client_event_id'];

    protected function casts(): array
    {
        return ['occurred_at' => 'immutable_datetime', 'client_occurred_at' => 'immutable_datetime'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
