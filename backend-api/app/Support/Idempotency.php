<?php

namespace App\Support;

use App\Models\IdempotencyRequest;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

class Idempotency
{
    public function run(User $user, string $scope, string $key, array $payload, Closure $operation): array
    {
        $hash = hash('sha256', json_encode($payload, JSON_THROW_ON_ERROR));

        return DB::transaction(function () use ($user, $scope, $key, $hash, $operation) {
            User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            $record = IdempotencyRequest::query()
                ->where('user_id', $user->id)
                ->where('route_scope', $scope)
                ->where('key', $key)
                ->lockForUpdate()
                ->first();

            if ($record && $record->expires_at->isFuture()) {
                if (! hash_equals($record->request_hash, $hash)) {
                    throw new ApiException('Kunci idempotensi sudah dipakai untuk data berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
                }
                if ($record->state === 'completed') {
                    return [$record->response_status, $record->response_json];
                }

                throw new ApiException('Permintaan dengan kunci ini masih diproses.', 'IDEMPOTENCY_IN_PROGRESS');
            }

            if ($record) {
                $record->delete();
            }

            $record = IdempotencyRequest::create([
                'user_id' => $user->id,
                'route_scope' => $scope,
                'key' => $key,
                'request_hash' => $hash,
                'expires_at' => now()->addDays(7),
                'state' => 'processing',
            ]);

            [$status, $response] = $operation();
            $record->update(['state' => 'completed', 'response_status' => $status, 'response_json' => $response]);

            return [$status, $response];
        }, 3);
    }
}
