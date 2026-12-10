<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripEvent extends Model
{
    protected $fillable = ['trip_id', 'kind', 'location_label', 'latitude', 'longitude', 'started_at', 'ended_at', 'notes', 'actor_id', 'client_event_id', 'client_payload_hash'];

    protected function casts(): array
    {
        return ['started_at' => 'immutable_datetime', 'ended_at' => 'immutable_datetime'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
