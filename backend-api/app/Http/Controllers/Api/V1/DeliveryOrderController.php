<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDeliveryOrderRequest;
use App\Http\Requests\UpdateDeliveryOrderRequest;
use App\Models\Customer;
use App\Models\DeliveryOrder;
use App\Models\DeliveryOrderItem;
use App\Models\DoPhoto;
use App\Models\Container;
use App\Services\AssignmentService;
use App\Services\PhotoVerificationService;
use App\Models\Trip;
use App\Support\ApiException;
use App\Support\Audit;
use App\Support\DocumentNumber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

class DeliveryOrderController extends Controller
{
    public function index(Request $request)
    {
        Gate::authorize('viewAny', DeliveryOrder::class);
        $filters = $request->validate([
            'status' => ['nullable', 'in:draft,confirmed,in_progress,completed,cancelled'],
            'search' => ['nullable', 'string', 'max:100'],
            'date_from' => ['nullable', 'date'],
            'date_to' => ['nullable', 'date', function (string $attribute, mixed $value, \Closure $fail) use ($request): void {
                $dateFrom = $request->input('date_from');
                if ($value && $dateFrom && $value < $dateFrom) {
                    $fail('Tanggal sampai harus sama atau setelah tanggal dari.');
                }
            }],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'driver_id' => ['nullable', 'integer', 'exists:drivers,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $orders = DeliveryOrder::query()->with(['customer', 'items.trips'])
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['date_from'] ?? null, fn ($query, $date) => $query->whereDate('order_date', '>=', $date))
            ->when($filters['date_to'] ?? null, fn ($query, $date) => $query->whereDate('order_date', '<=', $date))
            ->when($filters['customer_id'] ?? null, fn ($query, $customerId) => $query->where('customer_id', $customerId))
            ->when($filters['driver_id'] ?? null, fn ($query, $driverId) => $query->whereHas('items.trips', fn ($trips) => $trips->where('driver_id', $driverId)))
            ->when($filters['search'] ?? null, fn ($query, $search) => $query->where(function ($query) use ($search) {
                $query->where('number', 'like', '%'.$search.'%')
                    ->orWhere('nomor_kontainer', 'like', '%'.$search.'%')
                    ->orWhereHas('customer', fn ($q) => $q->where('name', 'like', '%'.$search.'%'));
            }))
            ->orderByDesc('order_date')->orderByDesc('id')->paginate($filters['per_page'] ?? 25);

        return response()->json([
            'data' => $orders->getCollection()->map(fn ($order) => $this->present($order)),
            'links' => ['first' => $orders->url(1), 'last' => $orders->url($orders->lastPage()), 'prev' => $orders->previousPageUrl(), 'next' => $orders->nextPageUrl()],
            'meta' => ['current_page' => $orders->currentPage(), 'last_page' => $orders->lastPage(), 'per_page' => $orders->perPage(), 'total' => $orders->total()],
        ]);
    }

    public function store(StoreDeliveryOrderRequest $request, DocumentNumber $numbers, AssignmentService $assignments, Audit $audit)
    {
        Gate::authorize('create', DeliveryOrder::class);
        $data = $request->validated();
        $assignment = $data['assignment'] ?? null;
        $externalDocument = $data['file_do_perusahaan'] ?? null;
        unset($data['file_do_perusahaan']);
        unset($data['assignment']);
        if (isset($data['lokasi_pickup_depo'])) $data['origin_name'] = $data['lokasi_pickup_depo'];
        if (isset($data['kota_tujuan'])) $data['destination_name'] = $data['kota_tujuan'];
        $storedPath = null;
        try {
            $order = DB::transaction(function () use ($request, $data, $assignment, $numbers, $assignments, $audit, $externalDocument, &$storedPath) {
                $customer = Customer::query()->whereKey($data['customer_id'])->lockForUpdate()->firstOrFail();
                if (! $customer->is_active) {
                    throw new ApiException('Customer tidak aktif.', 'CUSTOMER_INACTIVE', 422);
                }
                if ($externalDocument) {
                    $storedPath = $externalDocument->store('external-dos', 'public');
                    $data['file_do_perusahaan'] = $storedPath;
                }
                $order = DeliveryOrder::create([
                    ...collect($data)->except('items')->all(),
                    'number' => $numbers->next('DO'),
                    'status' => 'draft',
                    'version' => 1,
                    'created_by' => $request->user()->id,
                ]);
                $items = $order->items()->createMany($data['items']);
                $order->update([
                    'nomor_do' => $order->number,
                    'ukuran_kontainer' => $items[0]->container_size,
                    'catatan_muatan' => $order->notes,
                    'lokasi_depo_asal' => $order->origin_name,
                    'lokasi_tujuan' => $order->destination_name,
                    'tanggal_muat' => $order->order_date,
                    'tarif_pengiriman' => collect($data['items'])->sum(fn ($item) => (float) $item['quantity'] * (float) $item['unit_price']),
                ]);
                $audit->record($request->user(), 'delivery_order.created', 'delivery_order', $order->id, ['number' => $order->number]);
                if ($assignment) {
                    if (empty($assignment['container_id'])) {
                        $assignment['container_id'] = Container::where('number', strtoupper(trim($assignment['container_number'])))->value('id');
                    }
                    unset($assignment['container_number']);
                    $order->update(['status' => 'confirmed', 'version' => $order->version + 1]);
                    $audit->record($request->user(), 'delivery_order.confirmed', 'delivery_order', $order->id, ['status' => 'confirmed']);
                    $assignments->assign($request->user(), $items[0]->id, [
                        ...$assignment,
                        'planned_start_at' => $order->planned_start_at->toISOString(),
                        'planned_end_at' => $order->planned_end_at->toISOString(),
                        'expected_do_version' => $order->version,
                    ]);
                }
                return $order;
            }, 3);
        } catch (\Throwable $exception) {
            if ($storedPath) Storage::disk('public')->delete($storedPath);
            throw $exception;
        }

        return response()->json(['data' => $this->present($order->load(['customer', 'items.trips']))], 201);
    }

    public function show(DeliveryOrder $deliveryOrder)
    {
        Gate::authorize('view', $deliveryOrder);
        return response()->json(['data' => $this->present($deliveryOrder->load(['customer', 'items.trips.unit', 'items.trips.driver.user', 'items.trips.container', 'invoices']))]);
    }

    public function update(UpdateDeliveryOrderRequest $request, DeliveryOrder $deliveryOrder, Audit $audit)
    {
        Gate::authorize('update', $deliveryOrder);
        $data = $request->validated();
        $externalDocument = $data['file_do_perusahaan'] ?? null;
        unset($data['file_do_perusahaan']);
        $oldPath = $deliveryOrder->file_do_perusahaan;
        $storedPath = null;
        try {
            $order = DB::transaction(function () use ($request, $deliveryOrder, $data, $audit, $externalDocument, &$storedPath) {
                $order = DeliveryOrder::query()->whereKey($deliveryOrder->id)->lockForUpdate()->firstOrFail();
                if ($order->status !== 'draft') {
                    throw new ApiException('Hanya DO draft yang dapat diubah.', 'DO_NOT_EDITABLE');
                }
                if ($order->version !== $data['expected_version']) {
                    throw new ApiException('DO berubah. Muat ulang sebelum menyimpan.', 'STALE_VERSION');
                }
                if (isset($data['customer_id']) && ! Customer::whereKey($data['customer_id'])->where('is_active', true)->exists()) {
                    throw new ApiException('Customer tidak aktif.', 'CUSTOMER_INACTIVE', 422);
                }
                if ($externalDocument) {
                    $storedPath = $externalDocument->store('external-dos', 'public');
                    $data['file_do_perusahaan'] = $storedPath;
                }
                if (isset($data['lokasi_pickup_depo'])) $data['origin_name'] = $data['lokasi_pickup_depo'];
                if (isset($data['kota_tujuan'])) $data['destination_name'] = $data['kota_tujuan'];
                $before = ['status' => $order->status, 'version' => $order->version];
                unset($data['expected_version']);
                $items = $data['items'] ?? null;
                unset($data['items']);
                $order->fill($data);
                $order->version++;
                $order->save();
                if ($items !== null) {
                    $order->items()->delete();
                    $order->items()->createMany($items);
                }
                $audit->record($request->user(), 'delivery_order.updated', 'delivery_order', $order->id, ['version' => $order->version], $before);
                return $order;
            }, 3);
        } catch (\Throwable $exception) {
            if ($storedPath) Storage::disk('public')->delete($storedPath);
            throw $exception;
        }
        if ($storedPath && $oldPath) Storage::disk('public')->delete($oldPath);

        return response()->json(['data' => $this->present($order->load(['customer', 'items.trips']))]);
    }

    public function destroy(Request $request, DeliveryOrder $deliveryOrder, Audit $audit)
    {
        Gate::authorize('delete', $deliveryOrder);
        $input = $request->validate(['expected_version' => ['required', 'integer', 'min:1']]);
        DB::transaction(function () use ($request, $deliveryOrder, $input, $audit) {
            $order = DeliveryOrder::query()->whereKey($deliveryOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->version !== $input['expected_version']) throw new ApiException('DO berubah. Muat ulang.', 'STALE_VERSION');
            if ($order->status !== 'draft' || $order->items()->whereHas('trips')->exists()) {
                throw new ApiException('Hanya DO draft tanpa perjalanan yang dapat dihapus.', 'DO_NOT_DELETABLE', 409);
            }
            $audit->record($request->user(), 'delivery_order.deleted', 'delivery_order', $order->id, null, ['number' => $order->number]);
            $order->items()->delete();
            $order->delete();
        }, 3);

        return response()->noContent();
    }

    public function photos(DeliveryOrder $deliveryOrder)
    {
        Gate::authorize('view', $deliveryOrder);
        $photos = $deliveryOrder->photos()->with('verifiedBy')->orderBy('id')->get();

        return response()->json(['data' => $photos->map(fn (DoPhoto $photo) => $this->presentPhoto($photo))]);
    }

    public function verifyPhoto(Request $request, DeliveryOrder $deliveryOrder, int $photoId, PhotoVerificationService $verification)
    {
        Gate::authorize('update', $deliveryOrder);
        $photo = $deliveryOrder->photos()->whereKey($photoId)->firstOrFail();
        $reviewed = $verification->verify($request->user(), $photo);

        return response()->json(['data' => $this->presentPhoto($reviewed->load('verifiedBy'))]);
    }

    public function rejectPhoto(Request $request, DeliveryOrder $deliveryOrder, int $photoId, PhotoVerificationService $verification)
    {
        Gate::authorize('update', $deliveryOrder);
        $input = $request->validate(['alasan' => ['required', 'string', 'min:3', 'max:2000']]);
        $photo = $deliveryOrder->photos()->whereKey($photoId)->firstOrFail();
        $reviewed = $verification->reject($request->user(), $photo, trim($input['alasan']));

        return response()->json(['data' => $this->presentPhoto($reviewed->load('verifiedBy'))]);
    }

    private function presentPhoto(DoPhoto $photo): array
    {
        return [
            'id' => $photo->id,
            'tahap_foto' => $photo->tahap_foto,
            'url' => asset('storage/'.ltrim($photo->file_path, '/')),
            'latitude' => $photo->latitude,
            'longitude' => $photo->longitude,
            'uploaded_at' => $photo->uploaded_at?->toISOString(),
            'status_verifikasi' => $photo->status_verifikasi,
            'catatan_penolakan' => $photo->catatan_penolakan,
            'verified_by' => $photo->verifiedBy?->name,
            'verified_at' => $photo->verified_at?->toISOString(),
        ];
    }
    public function confirm(Request $request, DeliveryOrder $deliveryOrder, Audit $audit)
    {
        Gate::authorize('update', $deliveryOrder);
        $input = $request->validate(['expected_version' => ['required', 'integer', 'min:1']]);
        $order = DB::transaction(function () use ($request, $deliveryOrder, $input, $audit) {
            $order = DeliveryOrder::query()->whereKey($deliveryOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->version !== $input['expected_version']) {
                throw new ApiException('DO berubah. Muat ulang sebelum konfirmasi.', 'STALE_VERSION');
            }
            if ($order->status !== 'draft' || ! $order->items()->exists()) {
                throw new ApiException('DO draft wajib memiliki detail sebelum dikonfirmasi.', 'DO_NOT_CONFIRMABLE');
            }
            $order->update(['status' => 'confirmed', 'version' => $order->version + 1]);
            $audit->record($request->user(), 'delivery_order.confirmed', 'delivery_order', $order->id, ['status' => 'confirmed']);
            return $order;
        }, 3);

        return response()->json(['data' => $this->present($order->load(['customer', 'items.trips']))]);
    }

    public function cancel(Request $request, DeliveryOrder $deliveryOrder, Audit $audit)
    {
        Gate::authorize('update', $deliveryOrder);
        $input = $request->validate([
            'expected_version' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:3', 'max:2000'],
        ]);
        $order = DB::transaction(function () use ($request, $deliveryOrder, $input, $audit) {
            $order = DeliveryOrder::query()->whereKey($deliveryOrder->id)->lockForUpdate()->firstOrFail();
            if ($order->version !== $input['expected_version']) {
                throw new ApiException('DO berubah. Muat ulang sebelum membatalkan.', 'STALE_VERSION');
            }
            if (in_array($order->status, ['completed', 'cancelled'], true)
                || $order->items()->whereHas('trips', fn ($query) => $query->whereNotIn('status', ['cancelled', 'failed']))->exists()) {
                throw new ApiException('Batalkan perjalanan aktif sebelum membatalkan DO.', 'DO_HAS_ACTIVE_TRIPS');
            }
            $order->update(['status' => 'cancelled', 'version' => $order->version + 1]);
            $audit->record($request->user(), 'delivery_order.cancelled', 'delivery_order', $order->id, ['status' => 'cancelled'], null, $input['reason']);
            return $order;
        }, 3);

        return response()->json(['data' => $this->present($order->load(['customer', 'items.trips']))]);
    }

    private function present(DeliveryOrder $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'status' => $order->status,
            'status_label' => match ($order->status) {
                'draft' => 'Draft', 'confirmed' => 'Dikonfirmasi', 'in_progress' => 'Berjalan',
                'completed' => 'Selesai', 'cancelled' => 'Dibatalkan', default => $order->status,
            },
            'version' => $order->version,
            'order_date' => $order->order_date?->toDateString(),
            'customer' => ['id' => $order->customer?->id, 'name' => $order->customer?->name ?? '-'],
            'origin_name' => $order->origin_name,
            'origin_address' => $order->origin_address,
            'destination_name' => $order->destination_name,
            'destination_address' => $order->destination_address,
            'nomor_kontainer' => $order->nomor_kontainer,
            'ukuran_kontainer' => $order->ukuran_kontainer ?: $order->items->first()?->container_size,
            'nomor_segel' => $order->nomor_segel,
            'nomor_npe' => $order->nomor_npe,
            'sumber_do' => $order->sumber_do,
            'lokasi_pickup_depo' => $order->lokasi_pickup_depo,
            'depo_kembali' => $order->depo_kembali,
            'kota_tujuan' => $order->kota_tujuan,
            'no_do_perusahaan' => $order->no_do_perusahaan,
            'file_do_perusahaan' => $order->file_do_perusahaan,
            'external_do_url' => $order->file_do_perusahaan
                ? URL::temporarySignedRoute('driver.documents.external-do', now()->addDays(7), ['deliveryOrder' => $order->id], false)
                : null,
            'nama_kapal' => $order->nama_kapal,
            'tgl_tiba' => $order->tgl_tiba?->toDateString(),
            'no_bl' => $order->no_bl,
            'no_aju' => $order->no_aju,
            'party_kontainer' => $order->party_kontainer,
            'qty_packages' => $order->qty_packages,
            'qty_metric_ton' => $order->qty_metric_ton,
            'planned_start_at' => $order->planned_start_at?->toISOString(),
            'planned_end_at' => $order->planned_end_at?->toISOString(),
            'notes' => $order->notes,
            'items' => $order->items->map(fn ($item) => [
                'id' => $item->id, 'cargo_type' => $item->cargo_type, 'container_size' => $item->container_size,
                'quantity' => $item->quantity, 'unit_price' => $item->unit_price,
                'completed_quantity' => $item->trips->where('status', 'completed')->count(),
                'trips' => $item->trips->map(fn ($trip) => [
                    'id' => $trip->id, 'number' => $trip->number, 'status' => $trip->status,
                    'no_surat_jalan_pjl' => $trip->no_surat_jalan_pjl, 'status_sj_pjl' => $trip->status_sj_pjl,
                    'waybill_pdf_url' => route('admin.trips.waybill', ['trip' => $trip->id]),
                ]),
            ]),
        ];
    }
}
