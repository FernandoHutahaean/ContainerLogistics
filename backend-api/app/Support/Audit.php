<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\DB;

class Audit
{
    public function record(User $actor, string $action, string $subjectType, ?int $subjectId, array $after = [], ?array $before = null, ?string $reason = null): void
    {
        DB::table('audit_logs')->insert([
            'actor_id' => $actor->id,
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'safe_before' => $before ? json_encode($before) : null,
            'safe_after' => $after ? json_encode($after) : null,
            'reason' => $reason,
            'request_id' => request()->attributes->get('request_id'),
            'created_at' => now(),
        ]);
    }
}
