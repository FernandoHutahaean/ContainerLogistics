<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripLocation extends Model
{
    public $timestamps = false;
    protected $fillable = ['trip_id', 'latitude', 'longitude', 'accuracy_m', 'speed_kph', 'recorded_at', 'received_at', 'client_event_id'];

    protected function casts(): array
    {
        return ['recorded_at' => 'immutable_datetime', 'received_at' => 'immutable_datetime'];
    }

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
