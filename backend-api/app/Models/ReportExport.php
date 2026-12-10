<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReportExport extends Model
{
    protected $fillable = ['user_id', 'report_type', 'filters', 'status', 'private_path', 'failure_message', 'expires_at'];

    protected function casts(): array
    {
        return ['filters' => 'array', 'expires_at' => 'immutable_datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
