<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TripProof extends Model
{
    protected $fillable = ['trip_id', 'uploaded_by', 'kind', 'private_path', 'mime_type', 'size_bytes', 'sha256', 'state', 'recipient_name', 'notes', 'client_event_id', 'client_payload_hash'];
    protected $hidden = ['private_path', 'sha256'];

    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }
}
