<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\DeliveryCheckpoint;
use App\Enums\DeliveryProofKind;
use App\Enums\PhotoStage;
use App\Enums\PhotoVerificationStatus;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Controller;
use App\Events\DeliveryOrderCheckpointRecorded;
use App\Models\DeliveryOrder;
use App\Models\DoCheckpoint;
use App\Models\DoPhoto;
use App\Models\Driver;
use App\Models\GpsLog;
use App\Models\Trip;
use App\Models\Unit;
use App\Services\DeliveryLocationRecorder;
use App\Support\ApiException;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class OrderController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'status' => ['nullable', 'string', 'max:80'],
            'search' => ['nullable', 'string', 'max:120'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $allowed = ['siap_berangkat', 'dalam_perjalanan', 'selesai', 'dibatalkan'];
        $statuses = isset($filters['status']) ? array_filter(explode(',', $filters['status'])) : ['siap_berangkat', 'dalam_perjalanan'];
        if (array_diff($statuses, $allowed)) {
            throw new ApiException('Filter status DO tidak valid.', 'VALIDATION_FAILED', 422, ['status' => ['Status DO tidak dikenal.']]);
        }
        $driverId = $request->user()->driver->id;
        $orders = DeliveryOrder::query()->where('driver_id', $driverId)
            ->whereIn('status_mobile', $statuses)
            ->when($filters['search'] ?? null, function ($query, string $search): void {
                $query->where(function ($builder) use ($search): void {
                    $builder->where('nomor_do', 'like', '%'.$search.'%')
                        ->orWhere('number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', fn ($customer) => $customer->where('nama_perusahaan', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%'));
                });
            })
            ->with(['customer', 'unit', 'photos.verifiedBy', 'trips', 'checkpoints'])
            ->orderByDesc('tanggal_muat')->orderByDesc('id')->paginate($filters['per_page'] ?? 15);

        return response()->json([
            'status' => 'success', 'message' => 'Berhasil.',
            'data' => $orders->getCollection()->map(fn (DeliveryOrder $order) => $this->present($order)),
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
        ]);
    }

    public function show(Request $request, int $order)
    {
        $record = $this->ownedOrder($request, $order)->load(['customer', 'unit', 'photos.verifiedBy', 'trips', 'checkpoints']);
        return response()->json(['status' => 'success', 'message' => 'Berhasil.', 'data' => $this->present($record)]);
    }

    public function start(Request $request, int $order, DeliveryLocationRecorder $locations)
    {
        if ($request->filled('nomor_kontainer')) {
            $request->merge(['nomor_kontainer' => strtoupper(trim((string) $request->input('nomor_kontainer')))]);
        }
        $input = $request->validate([
            'nomor_kontainer' => ['required', 'string', 'max:15', 'regex:/^[A-Z]{4}\d{6,7}$/'],
            'nomor_segel' => ['nullable', 'string', 'max:40'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ], ['nomor_kontainer.regex' => 'Format nomor kontainer tidak valid. Contoh: CONT001234']);
        $driver = $request->user()->driver;

        [$record, $checkpoint] = DB::transaction(function () use ($driver, $input, $order, $request): array {
            $record = DeliveryOrder::query()->whereKey($order)->where('driver_id', $driver->id)->lockForUpdate()->firstOrFail();
            if ($record->status_mobile !== 'siap_berangkat') {
                throw new ApiException('DO tidak dapat dimulai.', 'DO_NOT_STARTABLE', 409);
            }
            $unit = Unit::query()->whereKey($record->unit_id)->lockForUpdate()->firstOrFail();
            if ($unit->status === 'terkunci_servis') {
                throw new ApiException('Unit sedang dalam servis bengkel.', 'UNIT_SERVICE_LOCKED', 409);
            }
            if ($unit->status !== 'tersedia' || $unit->administrative_status !== 'active') {
                throw new ApiException('Unit tidak tersedia untuk perjalanan.', 'UNIT_NOT_AVAILABLE', 409);
            }
            if (DeliveryOrder::query()->where('driver_id', $driver->id)->where('status_mobile', 'dalam_perjalanan')->whereKeyNot($record->id)->exists()) {
                throw new ApiException('Supir sudah memiliki DO yang sedang dalam perjalanan.', 'DRIVER_ALREADY_IN_TRANSIT', 409);
            }

            $now = now();
            $record->update([
                'nomor_kontainer' => strtoupper(trim($input['nomor_kontainer'])),
                'nomor_segel' => isset($input['nomor_segel']) ? trim($input['nomor_segel']) : $record->nomor_segel,
                'status_mobile' => 'dalam_perjalanan',
                'status' => 'in_progress',
                'waktu_mulai_gps' => $now,
            ]);
            $unit->update(['status' => 'dalam_perjalanan']);
            $driver->update(['status_tugas' => 'bertugas']);

            $trips = Trip::query()->whereIn('delivery_order_item_id', DB::table('delivery_order_items')->select('id')->where('delivery_order_id', $record->id))
                ->where('driver_id', $driver->id)->whereIn('status', ['assigned', 'accepted'])->lockForUpdate()->get();
            foreach ($trips as $trip) {
                $fromStatus = $trip->status;
                $trip->update(['status' => 'in_transit', 'started_at' => $now, 'container_number_confirmed_at' => $now, 'version' => $trip->version + 1]);
                $trip->histories()->create([
                    'from_status' => $fromStatus, 'to_status' => 'in_transit', 'actor_id' => $request->user()->id,
                    'occurred_at' => $now, 'reason' => 'Perjalanan dimulai dari aplikasi supir.', 'client_event_id' => (string) Str::uuid(),
                ]);
            }

            $checkpoint = DoCheckpoint::create([
                'delivery_order_id' => $record->id, 'kode_checkpoint' => DeliveryCheckpoint::DepartedPool->value,
                'lokasi' => 'Pool PJL', 'latitude' => $input['latitude'], 'longitude' => $input['longitude'],
                'checked_in_at' => $now, 'recorded_by' => $request->user()->id,
            ]);
            GpsLog::create([
                'delivery_order_id' => $record->id, 'unit_id' => $unit->id,
                'latitude' => $input['latitude'], 'longitude' => $input['longitude'], 'speed' => null, 'recorded_at' => $now,
            ]);
            return [$record->fresh(['customer', 'unit', 'photos.verifiedBy', 'trips', 'checkpoints']), $checkpoint];
        }, 3);

        try {
            event(new DeliveryOrderCheckpointRecorded($this->presentCheckpoint($checkpoint, $record)));
        } catch (Throwable $error) {
            Log::warning('Reverb checkpoint event could not be delivered.', ['exception' => $error::class]);
        }
        $locations->record($record, ['latitude' => $input['latitude'], 'longitude' => $input['longitude'], 'recorded_at' => $checkpoint->checked_in_at]);
        return response()->json(['status' => 'success', 'message' => 'Perjalanan dimulai. Auto-GPS aktif.', 'data' => [...$this->present($record), 'gps_interval_seconds' => 15]]);
    }

    public function checkInCheckpoint(Request $request, int $order, DeliveryLocationRecorder $locations)
    {
        $input = $request->validate([
            'kode_checkpoint' => ['required', 'string', 'in:'.implode(',', DeliveryCheckpoint::values())],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:5000'],
            'is_mock_location' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'catatan' => ['nullable', 'string', 'max:1000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'checked_in_at' => ['nullable', 'date'],
        ]);
        if (! empty($input['is_mock_location'])) {
            throw new ApiException(
                'Lokasi palsu (Fake GPS) terdeteksi. Matikan aplikasi mock location untuk mengonfirmasi checkpoint.',
                'MOCK_LOCATION_DETECTED',
                422,
            );
        }
        $driver = $request->user()->driver;
        $proofPath = null;
        if ($request->hasFile('photo')) {
            $proofPath = 'checkpoint-photos/'.$order.'/'.Str::uuid().'.jpg';
            Storage::disk('public')->put($proofPath, $this->compressedJpeg($request->file('photo')->getRealPath()));
        }
        $noteText = trim((string) ($input['notes'] ?? $input['catatan'] ?? ''));

        [$checkpoint, $record, $created] = DB::transaction(function () use ($driver, $input, $order, $request, $proofPath, $noteText): array {
            $record = DeliveryOrder::query()->whereKey($order)->where('driver_id', $driver->id)->lockForUpdate()->firstOrFail();
            $existing = DoCheckpoint::query()->where('delivery_order_id', $record->id)
                ->where('kode_checkpoint', $input['kode_checkpoint'])->first();
            if ($existing) {
                return [$existing, $record->load(['customer', 'unit', 'photos.verifiedBy', 'checkpoints', 'trips']), false];
            }
            if ($record->status_mobile !== 'dalam_perjalanan') {
                throw new ApiException('Checkpoint hanya dapat dicatat saat DO masih berjalan.', 'DO_NOT_IN_TRANSIT', 409);
            }

            $recorded = $record->checkpoints()->pluck('kode_checkpoint')->all();
            $next = collect(DeliveryCheckpoint::cases())->first(fn (DeliveryCheckpoint $stage) => ! in_array($stage->value, $recorded, true));
            if (! $next || $next->value !== $input['kode_checkpoint']) {
                throw new ApiException(
                    'Checkpoint harus dicatat berurutan.'.($next ? ' Tahap berikutnya: '.$next->value.'.' : ' Semua tahap sudah tercatat.'),
                    'CHECKPOINT_OUT_OF_ORDER', 409, ['next_checkpoint' => $next?->value],
                );
            }

            $checkpointCode = DeliveryCheckpoint::from($input['kode_checkpoint']);
            if ($checkpointCode === DeliveryCheckpoint::ReturnedDepot) {
                $missing = $this->missingCustomerProofs($record);
                if ($missing) {
                    throw new ApiException('Lengkapi foto kontainer, foto segel, dan Surat Jalan bertanda tangan sebelum kembali ke depo.', 'CP4_PROOFS_INCOMPLETE', 422, ['missing' => $missing]);
                }
            }

            $record->loadMissing('customer');
            $locationLabel = match ($checkpointCode) {
                DeliveryCheckpoint::DepartedPool => 'Pool PJL',
                DeliveryCheckpoint::ArrivedPickupDepot, DeliveryCheckpoint::LeftPickupDepot => $record->lokasi_pickup_depo ?: $record->origin_name,
                DeliveryCheckpoint::ArrivedCustomer => $record->destination_name ?: $record->customer?->name,
                DeliveryCheckpoint::ReturnedDepot, DeliveryCheckpoint::EmptyContainerDropped => $record->depo_kembali,
            };
            $checkedInAt = now();
            if (! empty($input['checked_in_at'])) {
                $parsed = CarbonImmutable::parse($input['checked_in_at'])->utc();
                if ($parsed->lessThanOrEqualTo(now()->addMinutes(5))) {
                    $checkedInAt = $parsed;
                }
            }
            $checkpoint = DoCheckpoint::create([
                'delivery_order_id' => $record->id,
                'kode_checkpoint' => $checkpointCode->value,
                'lokasi' => $locationLabel,
                'latitude' => $input['latitude'],
                'longitude' => $input['longitude'],
                'accuracy_m' => $input['accuracy_m'] ?? null,
                'is_mock_location' => false,
                'proof_photo_path' => $proofPath,
                'notes' => $noteText !== '' ? $noteText : null,
                'checked_in_at' => $checkedInAt,
                'synced_at' => now(),
                'recorded_by' => $request->user()->id,
            ]);
            GpsLog::create([
                'delivery_order_id' => $record->id, 'unit_id' => $record->unit_id,
                'latitude' => $input['latitude'], 'longitude' => $input['longitude'],
                'speed' => null, 'recorded_at' => $checkedInAt,
            ]);

            $trips = Trip::query()->whereIn('delivery_order_item_id', DB::table('delivery_order_items')->select('id')->where('delivery_order_id', $record->id))
                ->where('driver_id', $driver->id)->whereIn('status', ['in_transit', 'arrived'])->lockForUpdate()->get();
            if ($checkpointCode === DeliveryCheckpoint::ArrivedCustomer) {
                foreach ($trips->where('status', 'in_transit') as $trip) {
                    $fromStatus = $trip->status;
                    $trip->update(['status' => 'arrived', 'arrived_at' => $checkedInAt, 'version' => $trip->version + 1]);
                    $trip->histories()->create([
                        'from_status' => $fromStatus, 'to_status' => 'arrived', 'actor_id' => $request->user()->id,
                        'occurred_at' => $checkedInAt, 'reason' => 'Tiba di gudang customer (CP4).', 'client_event_id' => (string) Str::uuid(),
                    ]);
                }
            }

            if ($checkpointCode === DeliveryCheckpoint::EmptyContainerDropped) {
                $record->update(['status_mobile' => 'selesai', 'status' => 'completed', 'waktu_selesai' => $checkedInAt]);
                $unit = Unit::query()->whereKey($record->unit_id)->lockForUpdate()->firstOrFail();
                if ($unit->status !== 'terkunci_servis') {
                    $unit->update(['status' => 'tersedia']);
                }
                $driver->update(['status_tugas' => 'standby']);
                foreach ($trips as $trip) {
                    $fromStatus = $trip->status;
                    $trip->update(['status' => 'completed', 'completed_at' => $checkedInAt, 'version' => $trip->version + 1]);
                    $trip->histories()->create([
                        'from_status' => $fromStatus, 'to_status' => 'completed', 'actor_id' => $request->user()->id,
                        'occurred_at' => $checkedInAt, 'reason' => 'Kontainer kosong diserahkan di depo.', 'client_event_id' => (string) Str::uuid(),
                    ]);
                }
            }

            return [$checkpoint, $record->fresh(['customer', 'unit', 'photos.verifiedBy', 'checkpoints', 'trips']), true];
        }, 3);

        if ($created) {
            try {
                event(new DeliveryOrderCheckpointRecorded($this->presentCheckpoint($checkpoint, $record)));
            } catch (Throwable $error) {
                Log::warning('Reverb checkpoint event could not be delivered.', ['exception' => $error::class]);
            }
            $locations->record($record, ['latitude' => $input['latitude'], 'longitude' => $input['longitude'], 'recorded_at' => $checkpoint->checked_in_at]);
            try {
                $stageLabel = DeliveryCheckpoint::from($checkpoint->kode_checkpoint)->label();
                $doNo = $record->nomor_do ?: $record->number;
                $coords = number_format((float) $checkpoint->latitude, 4).', '.number_format((float) $checkpoint->longitude, 4);
                $cardBody = "Konfirmasi {$stageLabel} ({$doNo})\nGPS: {$coords} • {$checkpoint->lokasi}"
                    .($checkpoint->notes ? "\nCatatan: {$checkpoint->notes}" : '');
                ChatController::recordCheckpointCard(
                    $driver->id,
                    $record->id,
                    $request->user()->id,
                    $cardBody,
                    $checkpoint->proof_photo_path,
                    [
                        'kode_checkpoint' => $checkpoint->kode_checkpoint,
                        'label' => $stageLabel,
                        'nomor_do' => $doNo,
                        'latitude' => (float) $checkpoint->latitude,
                        'longitude' => (float) $checkpoint->longitude,
                        'lokasi' => $checkpoint->lokasi,
                        'checked_in_at' => $checkpoint->checked_in_at?->toISOString(),
                    ],
                );
            } catch (Throwable $error) {
                Log::warning('Checkpoint chat card could not be created.', ['exception' => $error::class]);
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => $checkpoint->kode_checkpoint === DeliveryCheckpoint::EmptyContainerDropped->value
                ? 'Kontainer kosong sudah diserahkan di depo. DO selesai dan armada tersedia.'
                : 'Checkpoint berhasil dicatat.',
            'data' => $this->present($record),
        ], $created ? Response::HTTP_CREATED : Response::HTTP_OK);
    }

    public function uploadPhoto(Request $request, int $order)
    {
        $input = $request->validate([
            'jenis_bukti' => ['required_without:tahap_foto', 'nullable', 'string', 'in:'.implode(',', DeliveryProofKind::values())],
            'tahap_foto' => ['required_without:jenis_bukti', 'nullable', 'string', 'in:ambil_depo,tiba_tujuan,kembali_depo'],
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:5120'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'captured_at' => ['nullable', 'date'],
        ]);
        $kind = isset($input['jenis_bukti'])
            ? DeliveryProofKind::from($input['jenis_bukti'])
            : DeliveryProofKind::fromPhotoStage($input['tahap_foto']);
        $stage = $kind->photoStage()->value;
        if (isset($input['tahap_foto']) && $input['tahap_foto'] !== $stage) {
            throw new ApiException('Jenis bukti tidak sesuai dengan tahap foto.', 'PHOTO_KIND_STAGE_MISMATCH', 422);
        }
        $record = $this->ownedOrder($request, $order);
        $file = $request->file('photo');
        $path = 'do-photos/'.$record->id.'/'.Str::uuid().'.jpg';
        $oldPath = null;
        try {
            $photo = DB::transaction(function () use ($record, $input, $file, $path, $kind, $stage, &$oldPath): DoPhoto {
                $locked = DeliveryOrder::query()->whereKey($record->id)->lockForUpdate()->firstOrFail();
                $existing = DoPhoto::query()->where('delivery_order_id', $locked->id)->where('tahap_foto', $stage)->lockForUpdate()->first();
                $rejectedResubmission = $existing?->status_verifikasi === PhotoVerificationStatus::Rejected->value;
                $checkpointCodes = $locked->checkpoints()->pluck('kode_checkpoint')->all();
                $proofWindowOpen = in_array(DeliveryCheckpoint::ArrivedCustomer->value, $checkpointCodes, true)
                    && ! in_array(DeliveryCheckpoint::ReturnedDepot->value, $checkpointCodes, true);
                $rejectedResubmissionAfterCompletion = $rejectedResubmission && $locked->status_mobile === 'selesai';
                if (($locked->status_mobile !== 'dalam_perjalanan' || ! $proofWindowOpen) && ! $rejectedResubmissionAfterCompletion) {
                    throw new ApiException('Bukti customer hanya dapat diunggah setelah CP4 dan sebelum CP5.', 'PHOTO_WINDOW_CLOSED', 409);
                }
                if ($existing && (
                    $existing->status_verifikasi === PhotoVerificationStatus::Verified->value
                    || $existing->verified_at !== null
                )) {
                    throw new ApiException('Foto sudah diverifikasi dan tidak dapat diganti.', 'PHOTO_ALREADY_VERIFIED', 409);
                }
                $oldPath = $existing?->file_path;
                Storage::disk('public')->put($path, $this->compressedJpeg($file->getRealPath()));
                $photo = $existing ?: new DoPhoto(['delivery_order_id' => $locked->id, 'tahap_foto' => $stage]);
                $photo->fill([
                    'jenis_bukti' => $kind->value,
                    'file_path' => $path,
                    'latitude' => $input['latitude'],
                    'longitude' => $input['longitude'],
                    'uploaded_at' => $input['captured_at'] ?? now(),
                    'verified_by' => null,
                    'verified_at' => null,
                    'status_verifikasi' => PhotoVerificationStatus::Pending->value,
                    'catatan_penolakan' => null,
                ])->save();
                return $photo->fresh('verifiedBy');
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('public')->delete($path);
            throw $error;
        }
        if ($oldPath) {
            Storage::disk('public')->delete($oldPath);
        }

        $record->load(['customer', 'unit', 'photos.verifiedBy', 'checkpoints', 'trips']);
        return response()->json([
            'status' => 'success', 'message' => 'Foto berhasil diunggah.',
            'data' => [
                'photo' => $this->presentPhoto($photo),
                'photos_uploaded' => $record->photos()->count(),
                'photos_required' => count(PhotoStage::cases()),
                'missing' => $this->missingCustomerProofs($record),
                'can_complete' => $record->checkpoints()->where('kode_checkpoint', DeliveryCheckpoint::EmptyContainerDropped->value)->exists(),
            ],
        ], Response::HTTP_CREATED);
    }

    public function complete(Request $request, int $order)
    {
        $request->validate(['catatan' => ['nullable', 'string', 'max:2000']]);
        $record = $this->ownedOrder($request, $order)->load(['customer', 'unit', 'photos.verifiedBy', 'checkpoints', 'trips']);
        if ($record->checkpoints->contains('kode_checkpoint', DeliveryCheckpoint::EmptyContainerDropped->value)) {
            return response()->json(['status' => 'success', 'message' => 'DO selesai.', 'data' => $this->present($record)]);
        }
        $next = collect(DeliveryCheckpoint::cases())->first(fn (DeliveryCheckpoint $stage) => ! $record->checkpoints->contains('kode_checkpoint', $stage->value));

        throw new ApiException(
            'DO hanya selesai setelah supir mencatat CP6 di Depo Pengembalian.',
            'CP6_REQUIRED', 409,
            ['next_checkpoint' => $next?->value],
        );
    }

    public function syncBatch(Request $request, DeliveryLocationRecorder $locations)
    {
        $input = $request->validate([
            'checkpoints' => ['nullable', 'array', 'max:50'],
            'checkpoints.*.delivery_order_id' => ['required_with:checkpoints', 'integer', 'exists:delivery_orders,id'],
            'checkpoints.*.kode_checkpoint' => ['required_with:checkpoints', 'string', 'in:'.implode(',', DeliveryCheckpoint::values())],
            'checkpoints.*.latitude' => ['required_with:checkpoints', 'numeric', 'between:-90,90'],
            'checkpoints.*.longitude' => ['required_with:checkpoints', 'numeric', 'between:-180,180'],
            'checkpoints.*.checked_in_at' => ['nullable', 'date'],
            'gps_logs' => ['nullable', 'array', 'max:200'],
            'gps_logs.*.delivery_order_id' => ['required_with:gps_logs', 'integer', 'exists:delivery_orders,id'],
            'gps_logs.*.latitude' => ['required_with:gps_logs', 'numeric', 'between:-90,90'],
            'gps_logs.*.longitude' => ['required_with:gps_logs', 'numeric', 'between:-180,180'],
            'gps_logs.*.speed' => ['nullable', 'numeric', 'between:0,300'],
            'gps_logs.*.recorded_at' => ['required_with:gps_logs', 'date'],
        ]);

        $driver = $request->user()->driver;
        $checkpointsSynced = 0;
        $gpsSynced = 0;
        $errors = [];

        foreach ($input['checkpoints'] ?? [] as $idx => $item) {
            try {
                $subRequest = Request::create('', 'POST', [
                    'kode_checkpoint' => $item['kode_checkpoint'],
                    'latitude' => $item['latitude'],
                    'longitude' => $item['longitude'],
                    'checked_in_at' => $item['checked_in_at'] ?? null,
                ]);
                $subRequest->setUserResolver($request->getUserResolver());
                $this->checkInCheckpoint($subRequest, (int) $item['delivery_order_id'], $locations);
                $checkpointsSynced++;
            } catch (Throwable $error) {
                $errors[] = ['type' => 'checkpoint', 'index' => $idx, 'message' => $error->getMessage()];
            }
        }

        foreach ($input['gps_logs'] ?? [] as $idx => $point) {
            try {
                $order = DeliveryOrder::query()
                    ->whereKey((int) $point['delivery_order_id'])
                    ->where('driver_id', $driver->id)
                    ->first();
                if (! $order || $order->status_mobile !== 'dalam_perjalanan') {
                    continue;
                }
                $recordedAt = CarbonImmutable::parse($point['recorded_at'])->utc();
                if ($recordedAt->greaterThan(now()->addMinutes(5))) {
                    continue;
                }
                $duplicate = GpsLog::query()
                    ->where('delivery_order_id', $order->id)
                    ->where('recorded_at', $recordedAt)
                    ->where('latitude', $point['latitude'])
                    ->where('longitude', $point['longitude'])
                    ->exists();
                if (! $duplicate) {
                    GpsLog::create([
                        'delivery_order_id' => $order->id,
                        'unit_id' => $order->unit_id,
                        'latitude' => $point['latitude'],
                        'longitude' => $point['longitude'],
                        'speed' => $point['speed'] ?? null,
                        'recorded_at' => $recordedAt,
                    ]);
                    $locations->record($order, [...$point, 'recorded_at' => $recordedAt]);
                }
                $gpsSynced++;
            } catch (Throwable $error) {
                $errors[] = ['type' => 'gps', 'index' => $idx, 'message' => $error->getMessage()];
            }
        }

        return response()->json([
            'status' => 'success',
            'message' => 'Sinkronisasi offline selesai.',
            'data' => [
                'checkpoints_synced' => $checkpointsSynced,
                'gps_synced' => $gpsSynced,
                'errors' => $errors,
            ],
        ]);
    }

    private function ownedOrder(Request $request, int $id): DeliveryOrder
    {
        return DeliveryOrder::query()->whereKey($id)->where('driver_id', $request->user()->driver->id)->firstOrFail();
    }

    private function present(DeliveryOrder $order): array
    {
        $photos = $order->photos ?? $order->photos()->with('verifiedBy')->get();
        $trip = $order->trips?->where('driver_id', $order->driver_id)->sortByDesc('id')->first();
        return [
            'id' => $order->id,
            'nomor_do' => $order->nomor_do ?: $order->number,
            'customer' => $order->customer ? [
                'id' => $order->customer->id,
                'nama_perusahaan' => $order->customer->nama_perusahaan ?: $order->customer->name,
                'pic_name' => $order->customer->pic_name,
                'no_telp' => $order->customer->no_telp ?: $order->customer->phone,
            ] : null,
            'unit' => $order->unit ? [
                'id' => $order->unit->id,
                'kode_unit' => $order->unit->kode_unit ?: $order->unit->code,
                'nomor_polisi' => $order->unit->nomor_polisi ?: $order->unit->license_plate,
            ] : null,
            'nomor_kontainer' => $order->nomor_kontainer,
            'ukuran_kontainer' => $order->ukuran_kontainer,
            'nomor_segel' => $order->nomor_segel,
            'nomor_npe' => $order->nomor_npe,
            'sumber_do' => $order->sumber_do,
            'lokasi_pickup_depo' => $order->lokasi_pickup_depo,
            'depo_kembali' => $order->depo_kembali,
            'kota_tujuan' => $order->kota_tujuan,
            'no_do_perusahaan' => $order->no_do_perusahaan,
            'no_bl' => $order->no_bl,
            'no_aju' => $order->no_aju,
            'nama_kapal' => $order->nama_kapal,
            'tgl_tiba' => $order->tgl_tiba?->toDateString(),
            'external_do_url' => $order->file_do_perusahaan
                ? URL::temporarySignedRoute('driver.documents.external-do', now()->addDays(7), ['deliveryOrder' => $order->id], false)
                : null,
            'no_surat_jalan_pjl' => $trip?->no_surat_jalan_pjl,
            'status_sj_pjl' => $trip?->status_sj_pjl,
            'waybill_pdf_url' => $trip
                ? URL::temporarySignedRoute('driver.documents.waybill', now()->addMinutes(30), ['trip' => $trip->id], false)
                : null,
            'catatan_muatan' => $order->catatan_muatan ?: $order->notes,
            'lokasi_depo_asal' => $order->lokasi_pickup_depo ?: ($order->lokasi_depo_asal ?: $order->origin_name),
            'lokasi_tujuan' => $order->kota_tujuan ?: ($order->lokasi_tujuan ?: $order->destination_name),
            'tanggal_muat' => ($order->tanggal_muat ?: $order->order_date)?->toDateString(),
            'status' => $order->status_mobile,
            'waktu_mulai_gps' => $order->waktu_mulai_gps?->toISOString(),
            'waktu_selesai' => $order->waktu_selesai?->toISOString(),
            'photos_uploaded' => $photos->count(),
            'photos_required' => count(PhotoStage::cases()),
            'photos' => $photos->map(fn (DoPhoto $photo) => $this->presentPhoto($photo))->values(),
            'checkpoints' => ($order->checkpoints ?? collect())->map(fn (DoCheckpoint $checkpoint) => [
                'kode_checkpoint' => $checkpoint->kode_checkpoint,
                'label' => DeliveryCheckpoint::from($checkpoint->kode_checkpoint)->label(),
                'lokasi' => $checkpoint->lokasi,
                'latitude' => $checkpoint->latitude,
                'longitude' => $checkpoint->longitude,
                'accuracy_m' => $checkpoint->accuracy_m,
                'notes' => $checkpoint->notes,
                'proof_photo_url' => $checkpoint->proof_photo_path ? asset('storage/'.ltrim($checkpoint->proof_photo_path, '/')) : null,
                'checked_in_at' => $checkpoint->checked_in_at?->toISOString(),
            ])->values(),
        ];
    }

    private function presentPhoto(DoPhoto $photo): array
    {
        return [
            'id' => $photo->id,
            'tahap_foto' => $photo->tahap_foto,
            'jenis_bukti' => $photo->jenis_bukti ?: DeliveryProofKind::fromPhotoStage($photo->tahap_foto)->value,
            'url' => asset('storage/'.ltrim($photo->file_path, '/')),
            'latitude' => $photo->latitude,
            'longitude' => $photo->longitude,
            'uploaded_at' => $photo->uploaded_at?->toISOString(),
            'status_verifikasi' => $photo->status_verifikasi,
            'catatan_penolakan' => $photo->catatan_penolakan,
            'verified' => $photo->verified_at !== null,
            'verified_by' => $photo->verifiedBy?->name,
            'verified_at' => $photo->verified_at?->toISOString(),
        ];
    }

    private function missingCustomerProofs(DeliveryOrder $order): array
    {
        $available = $order->photos()->get(['tahap_foto', 'jenis_bukti'])
            ->map(fn (DoPhoto $photo) => $photo->jenis_bukti ?: DeliveryProofKind::fromPhotoStage($photo->tahap_foto)->value)
            ->all();

        return collect(DeliveryProofKind::cases())
            ->reject(fn (DeliveryProofKind $kind) => in_array($kind->value, $available, true))
            ->map(fn (DeliveryProofKind $kind) => $kind->label())
            ->values()->all();
    }

    private function presentCheckpoint(DoCheckpoint $checkpoint, DeliveryOrder $order): array
    {
        $trip = $order->trips?->where('driver_id', $order->driver_id)->sortByDesc('id')->first();
        $stage = DeliveryCheckpoint::from($checkpoint->kode_checkpoint);

        return [
            'id' => $checkpoint->id,
            'trip_id' => $trip?->id,
            'driver_id' => $order->driver_id,
            'delivery_order_id' => $order->id,
            'nomor_do' => $order->nomor_do ?: $order->number,
            'kode_checkpoint' => $checkpoint->kode_checkpoint,
            'label' => $stage->label(),
            'lokasi' => $checkpoint->lokasi,
            'latitude' => $checkpoint->latitude,
            'longitude' => $checkpoint->longitude,
            'checked_in_at' => $checkpoint->checked_in_at?->toISOString(),
        ];
    }
    private function compressedJpeg(string $sourcePath): string
    {
        $raw = (string) file_get_contents($sourcePath);
        if (! function_exists('imagecreatefromstring')) {
            return $raw;
        }
        $source = @imagecreatefromstring($raw);
        if (! $source) {
            throw new ApiException('Berkas foto tidak dapat dibaca.', 'PHOTO_FILE_INVALID', 422);
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = min(1, 1600 / max($width, $height));
        $targetWidth = max(1, (int) round($width * $scale));
        $targetHeight = max(1, (int) round($height * $scale));
        $target = imagecreatetruecolor($targetWidth, $targetHeight);
        imagecopyresampled($target, $source, 0, 0, 0, 0, $targetWidth, $targetHeight, $width, $height);
        ob_start();
        imagejpeg($target, null, 82);
        $jpeg = ob_get_clean();
        imagedestroy($source);
        imagedestroy($target);
        return $jpeg;
    }
}
