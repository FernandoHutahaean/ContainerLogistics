<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TripStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTripEventRequest;
use App\Http\Requests\StoreTripLocationsRequest;
use App\Http\Requests\StoreTripProofRequest;
use App\Http\Requests\TripStatusRequest;
use App\Models\Container;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\Driver;
use App\Models\Trip;
use App\Models\Unit;
use App\Models\TripEvent;
use App\Models\TripLocation;
use App\Models\TripProof;
use App\Services\TripPresenter;
use App\Services\TripService;
use App\Support\ApiException;
use App\Support\Audit;
use App\Support\Idempotency;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class DriverJobController extends Controller
{
    public function index(Request $request, TripPresenter $presenter)
    {
        $filters = $request->validate([
            'scope' => ['nullable', 'in:active,history,all'],
            'status' => ['nullable', 'in:assigned,accepted,in_transit,arrived,completed,cancelled,failed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $driverId = $request->user()->driver->id;
        $trips = Trip::query()->where('driver_id', $driverId)->with(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'container', 'driver.user', 'histories', 'proofs', 'locations'])
            ->when(($filters['scope'] ?? 'active') === 'active', fn ($query) => $query->whereIn('status', ['assigned', 'accepted', 'in_transit', 'arrived']))
            ->when(($filters['scope'] ?? null) === 'history', fn ($query) => $query->whereIn('status', ['completed', 'cancelled', 'failed']))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->orderByDesc('planned_start_at')->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $trips->getCollection()->map(fn ($trip) => $presenter->make($trip)),
            'links' => ['first' => $trips->url(1), 'last' => $trips->url($trips->lastPage()), 'prev' => $trips->previousPageUrl(), 'next' => $trips->nextPageUrl()],
            'meta' => ['current_page' => $trips->currentPage(), 'last_page' => $trips->lastPage(), 'per_page' => $trips->perPage(), 'total' => $trips->total()],
        ]);
    }

    public function show(Request $request, int $trip, TripPresenter $presenter)
    {
        $record = Trip::query()->whereKey($trip)->where('driver_id', $request->user()->driver->id)
            ->with(['deliveryOrderItem.deliveryOrder.customer', 'unit', 'container', 'driver.user', 'histories', 'proofs', 'locations'])
            ->firstOrFail();
        return response()->json(['data' => $presenter->make($record)]);
    }

    public function confirmContainerNumber(Request $request, int $trip, TripPresenter $presenter, Audit $audit)
    {
        $input = $request->validate([
            'container_number' => ['required', 'string', 'max:30'],
            'version' => ['required', 'integer', 'min:1'],
        ]);
        $record = DB::transaction(function () use ($request, $trip, $input, $audit) {
            $reference = Trip::query()->whereKey($trip)->where('driver_id', $request->user()->driver->id)->firstOrFail();
            $itemReference = DeliveryOrderItem::query()->findOrFail($reference->delivery_order_item_id);
            DeliveryOrder::query()->whereKey($itemReference->delivery_order_id)->lockForUpdate()->firstOrFail();
            DeliveryOrderItem::query()->whereKey($itemReference->id)->lockForUpdate()->firstOrFail();
            Unit::query()->whereKey($reference->unit_id)->lockForUpdate()->firstOrFail();
            $driver = Driver::query()->whereKey($reference->driver_id)->lockForUpdate()->firstOrFail();
            Container::query()->whereKey($reference->container_id)->lockForUpdate()->firstOrFail();
            $record = Trip::query()->whereKey($trip)->where('driver_id', $driver->id)->lockForUpdate()->firstOrFail();
            if ($record->status !== 'accepted') {
                throw new ApiException('Nomor kontainer hanya dapat dikonfirmasi setelah tugas diterima.', 'CONTAINER_CONFIRMATION_NOT_ALLOWED');
            }
            $container = Container::query()->whereKey($record->container_id)->firstOrFail();
            if (! hash_equals(strtoupper($container->number), strtoupper(trim($input['container_number'])))) {
                throw new ApiException('Nomor kontainer tidak cocok dengan tugas ini.', 'CONTAINER_NUMBER_MISMATCH', 422);
            }
            if ($record->container_number_confirmed_at) {
                return $record->fresh();
            }
            if ($record->version !== $input['version']) {
                throw new ApiException('Perjalanan berubah. Muat ulang sebelum mengonfirmasi nomor kontainer.', 'STALE_VERSION');
            }
            $record->update(['container_number_confirmed_at' => now(), 'version' => $record->version + 1]);
            $audit->record($request->user(), 'trip.container_number_confirmed', 'trip', $record->id, ['container_id' => $container->id]);
            return $record->fresh();
        }, 3);

        return response()->json(['data' => $presenter->make($record)]);
    }

    public function status(TripStatusRequest $request, int $trip, TripService $service, TripPresenter $presenter, Idempotency $idempotency)
    {
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key) || $key !== $request->validated('client_event_id')) {
            throw new ApiException('Idempotency-Key wajib sama dengan client_event_id.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }
        [$status, $body] = $idempotency->run($request->user(), 'trip.status.'.$trip, $key, $request->validated(), function () use ($request, $trip, $service, $presenter) {
            $record = $service->transition($request->user(), $trip, $request->validated());
            return [200, ['data' => $presenter->make($record)]];
        });

        return response()->json($body, $status);
    }

    public function proof(StoreTripProofRequest $request, int $trip, TripPresenter $presenter, Audit $audit, Idempotency $idempotency)
    {
        $input = $request->validated();
        $file = $request->file('file');
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key) || $key !== $input['client_event_id']) {
            throw new ApiException('Idempotency-Key wajib sama dengan client_event_id.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }

        $fileHash = hash_file('sha256', $file->getRealPath());
        $mime = $file->getMimeType();
        if (($mime === 'application/pdf' && $input['kind'] !== 'pod')
            || ($mime !== 'application/pdf' && $file->getSize() > 5 * 1024 * 1024)) {
            throw new ApiException('Foto maksimal 5 MB; PDF hanya diizinkan untuk POD dengan batas 10 MB.', 'PROOF_FILE_INVALID', 422);
        }
        $extension = $mime === 'application/pdf' ? 'pdf' : match ($mime) {
            'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
            default => throw new ApiException('Format bukti harus JPEG, PNG, WebP, atau PDF POD.', 'PROOF_FILE_INVALID', 422),
        };
        $fingerprint = hash('sha256', json_encode([
            'kind' => $input['kind'], 'file_sha256' => $fileHash,
            'recipient_name' => $input['recipient_name'] ?? null, 'notes' => $input['notes'] ?? null,
        ], JSON_THROW_ON_ERROR));

        $existing = TripProof::query()->where('trip_id', $trip)->where('client_event_id', $key)->first();
        if ($existing) {
            if ($existing->uploaded_by !== $request->user()->id || ! hash_equals((string) $existing->client_payload_hash, $fingerprint)) {
                throw new ApiException('client_event_id sudah digunakan dengan data bukti berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
            }
            return response()->json(['data' => $this->presentProof($existing)]);
        }

        $path = null;
        try {
            [$status, $body] = $idempotency->run(
                $request->user(),
                'trip.proof.'.$trip,
                $key,
                ['fingerprint' => $fingerprint],
                function () use ($request, $trip, $input, $file, $fileHash, $mime, $extension, $fingerprint, $audit, &$path) {
                    $locked = Trip::query()->whereKey($trip)->where('driver_id', $request->user()->driver->id)->lockForUpdate()->firstOrFail();
                    $prior = TripProof::query()->where('trip_id', $trip)->where('client_event_id', $input['client_event_id'])->first();
                    if ($prior) {
                        if ($prior->uploaded_by !== $request->user()->id || ! hash_equals((string) $prior->client_payload_hash, $fingerprint)) {
                            throw new ApiException('client_event_id sudah digunakan dengan data bukti berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
                        }
                        return [200, ['data' => $this->presentProof($prior)]];
                    }
                    if (($input['kind'] === 'initial_photo' && $locked->status !== 'accepted')
                        || (in_array($input['kind'], ['pod', 'final_photo'], true) && $locked->status !== 'arrived')) {
                        throw new ApiException('Bukti tidak sesuai dengan tahap perjalanan saat ini.', 'PROOF_STAGE_INVALID');
                    }
                    if (TripProof::where('trip_id', $trip)->where('kind', $input['kind'])->where('state', '!=', 'rejected')->count() >= 5) {
                        throw new ApiException('Maksimal lima bukti untuk setiap tahap.', 'PROOF_LIMIT_REACHED', 422);
                    }

                    $path = 'proofs/'.$trip.'/'.Str::uuid().'.'.$extension;
                    if (! Storage::disk('local')->putFileAs(dirname($path), $file, basename($path))) {
                        throw new ApiException('Bukti gagal disimpan. Coba unggah kembali.', 'PROOF_STORAGE_FAILED', 500);
                    }
                    $proof = TripProof::create([
                        'trip_id' => $trip, 'uploaded_by' => $request->user()->id, 'kind' => $input['kind'],
                        'private_path' => $path, 'mime_type' => $mime, 'size_bytes' => $file->getSize(),
                        'sha256' => $fileHash, 'client_payload_hash' => $fingerprint, 'state' => 'ready',
                        'recipient_name' => $input['recipient_name'] ?? null, 'notes' => $input['notes'] ?? null,
                        'client_event_id' => $input['client_event_id'],
                    ]);
                    $audit->record($request->user(), 'trip.proof_uploaded', 'trip', $trip, ['proof_id' => $proof->id, 'kind' => $input['kind']]);
                    return [201, ['data' => $this->presentProof($proof)]];
                },
            );
        } catch (\Throwable $error) {
            if ($path) Storage::disk('local')->delete($path);
            throw $error;
        }

        return response()->json($body, $status);
    }

    public function event(StoreTripEventRequest $request, int $trip, Audit $audit, Idempotency $idempotency)
    {
        $input = $request->validated();
        $key = $request->header('Idempotency-Key');
        if (! $key || ! Str::isUuid($key) || $key !== $input['client_event_id']) {
            throw new ApiException('Idempotency-Key wajib sama dengan client_event_id.', 'IDEMPOTENCY_KEY_REQUIRED', 422);
        }
        $fingerprint = hash('sha256', json_encode(collect($input)->except('client_event_id')->all(), JSON_THROW_ON_ERROR));
        $existing = TripEvent::query()->where('trip_id', $trip)->where('client_event_id', $key)->first();
        if ($existing) {
            if ($existing->actor_id !== $request->user()->id || ! hash_equals((string) $existing->client_payload_hash, $fingerprint)) {
                throw new ApiException('client_event_id sudah digunakan dengan kegiatan berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
            }
            return response()->json(['data' => ['id' => $existing->id, 'kind' => $existing->kind, 'started_at' => $existing->started_at->toISOString()]]);
        }
        [$status, $body] = $idempotency->run($request->user(), 'trip.event.'.$trip, $key, ['fingerprint' => $fingerprint], function () use ($request, $trip, $input, $audit, $fingerprint) {
            $record = Trip::query()->whereKey($trip)->where('driver_id', $request->user()->driver->id)->lockForUpdate()->firstOrFail();
            if (! in_array($record->status, ['accepted', 'in_transit', 'arrived'], true)) {
                throw new ApiException('Kegiatan hanya dapat dicatat pada perjalanan aktif.', 'TRIP_NOT_ACTIVE');
            }
            $existing = TripEvent::query()->where('trip_id', $trip)->where('client_event_id', $input['client_event_id'])->first();
            if ($existing) {
                if ($existing->actor_id !== $request->user()->id || ! hash_equals((string) $existing->client_payload_hash, $fingerprint)) {
                    throw new ApiException('client_event_id sudah digunakan dengan kegiatan berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
                }
                return [200, ['data' => ['id' => $existing->id, 'kind' => $existing->kind, 'started_at' => $existing->started_at->toISOString()]]];
            }
            $event = TripEvent::create([
                'trip_id' => $record->id, ...collect($input)->except('client_event_id')->all(),
                'started_at' => $input['started_at'] ?? now(), 'actor_id' => $request->user()->id,
                'client_event_id' => $input['client_event_id'], 'client_payload_hash' => $fingerprint,
            ]);
            $audit->record($request->user(), 'trip.event_recorded', 'trip', $record->id, ['kind' => $event->kind]);
            return [201, ['data' => ['id' => $event->id, 'kind' => $event->kind, 'started_at' => $event->started_at->toISOString()]]];
        });
        return response()->json($body, $status);
    }

    public function locations(StoreTripLocationsRequest $request, int $trip)
    {
        $record = Trip::query()->whereKey($trip)->where('driver_id', $request->user()->driver->id)->firstOrFail();
        $points = $request->validated('locations');
        $lateCompletedBatch = $record->status === 'completed'
            && $record->completed_at?->greaterThanOrEqualTo(now()->subHours(24))
            && collect($points)->every(fn ($point) => CarbonImmutable::parse($point['recorded_at'])->betweenIncluded(
                CarbonImmutable::parse($record->started_at),
                CarbonImmutable::parse($record->completed_at),
            ));
        if ($record->status !== 'in_transit' && ! $lateCompletedBatch) {
            throw new ApiException('Lokasi hanya diterima saat perjalanan berlangsung.', 'TRIP_NOT_IN_TRANSIT');
        }
        $rows = collect($points)->map(fn ($point) => [
            'trip_id' => $record->id,
            'latitude' => $point['latitude'],
            'longitude' => $point['longitude'],
            'accuracy_m' => $point['accuracy_m'] ?? null,
            'speed_kph' => $point['speed_kph'] ?? null,
            'recorded_at' => CarbonImmutable::parse($point['recorded_at'])->utc(),
            'received_at' => now(),
            'client_event_id' => $point['client_event_id'],
            'client_payload_hash' => hash('sha256', json_encode(collect($point)->except('client_event_id')->all(), JSON_THROW_ON_ERROR)),
        ])->all();
        $existing = DB::table('trip_locations')->where('trip_id', $record->id)->whereIn('client_event_id', collect($rows)->pluck('client_event_id'))->get()->keyBy('client_event_id');
        foreach ($rows as $row) {
            $prior = $existing->get($row['client_event_id']);
            if ($prior && $prior->client_payload_hash && ! hash_equals($prior->client_payload_hash, $row['client_payload_hash'])) {
                throw new ApiException('client_event_id sudah digunakan dengan koordinat berbeda.', 'IDEMPOTENCY_PAYLOAD_MISMATCH');
            }
        }
        $created = 0;
        foreach (array_chunk($rows, 100) as $chunk) {
            $created += DB::table('trip_locations')->insertOrIgnore($chunk);
        }
        return response()->json(['data' => ['accepted' => $created, 'duplicates' => count($rows) - $created]], 202);
    }

    public function downloadProof(Request $request, TripProof $proof): BinaryFileResponse
    {
        $proof->loadMissing('trip.driver');
        $owner = $request->user()->role === 'supir' && $proof->trip->driver->user_id === $request->user()->id;
        $staff = in_array($request->user()->role, ['super_admin', 'admin'], true);
        abort_unless($owner || $staff, 404);
        abort_unless(Storage::disk('local')->exists($proof->private_path), 404);
        return response()->download(Storage::disk('local')->path($proof->private_path), basename($proof->private_path), [
            'Content-Type' => $proof->mime_type,
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function presentProof(TripProof $proof): array
    {
        return [
            'id' => $proof->id, 'kind' => $proof->kind, 'state' => $proof->state,
            'recipient_name' => $proof->recipient_name, 'mime_type' => $proof->mime_type,
            'size_bytes' => $proof->size_bytes, 'download_url' => route('api.proofs.download', ['proof' => $proof->id]),
        ];
    }
}
