<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IdempotencyRequest extends Model
{
    protected $fillable = ['user_id', 'route_scope', 'key', 'request_hash', 'response_status', 'response_json', 'state', 'expires_at'];

    protected function casts(): array
    {
        return ['response_json' => 'array', 'expires_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
