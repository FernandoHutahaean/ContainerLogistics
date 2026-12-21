<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Container;
use App\Models\Customer;
use App\Models\Driver;
use App\Models\Unit;
use App\Models\User;
use App\Support\ApiException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Throwable;

class MasterDataController extends Controller
{
    public function index(Request $request, string $type)
    {
        $allowedRoles = $type === 'units'
            ? ['super_admin', 'admin', 'mekanik']
            : ($type === 'containers' ? ['super_admin'] : ['super_admin', 'admin']);
        abort_unless(in_array($request->user()->role, $allowedRoles, true), 403);
        $filters = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $model = $this->model($type);
        $query = $model::query();
        if ($type === 'drivers') {
            $query->with('user');
        }
        if ($search = $filters['search'] ?? null) {
            $column = match ($type) { 'units' => 'license_plate', 'drivers' => 'employee_code', 'containers' => 'number', default => 'name' };
            $query->where(function ($query) use ($type, $column, $search) {
                $query->where($column, 'like', '%'.$search.'%');
                if ($type === 'drivers') $query->orWhereHas('user', fn ($q) => $q->where('name', 'like', '%'.$search.'%'));
            });
        }
        $rows = $query->orderByDesc('id')->paginate($filters['per_page'] ?? 25);
        return response()->json(['data' => $rows->getCollection()->map(fn ($row) => $this->present($type, $row)), 'links' => $rows->linkCollection(), 'meta' => ['current_page' => $rows->currentPage(), 'last_page' => $rows->lastPage(), 'per_page' => $rows->perPage(), 'total' => $rows->total()]]);
    }

    public function store(Request $request, string $type)
    {
        $allowedRoles = $type === 'containers' ? ['super_admin'] : ['super_admin', 'admin'];
        abort_unless(in_array($request->user()->role, $allowedRoles, true), 403);
        $input = match ($type) {
            'customers' => $request->validate([
                'code' => ['required', 'string', 'max:30', 'unique:customers,code'], 'name' => ['required', 'string', 'max:160'],
                'billing_address' => ['required', 'string', 'max:5000'], 'phone' => ['required', 'string', 'max:25'],
                'pic_name' => ['required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:150'], 'tax_number' => ['nullable', 'string', 'max:64'],
            ]),
            'units' => $request->validate([
                'code' => ['required', 'string', 'max:30', 'unique:units,code'], 'license_plate' => ['required', 'string', 'max:20', 'unique:units,license_plate'],
                'supported_container_size' => ['required', 'in:20ft,40ft'], 'odometer_km' => ['required', 'integer', 'min:0'],
                'merk' => ['required', 'string', 'max:80'], 'jenis_kendaraan' => ['required', 'string', 'max:80'],
                'tahun' => ['required', 'integer', 'min:1980', 'max:2100'],
                'inspection_valid_until' => ['required', 'date'], 'registration_valid_until' => ['required', 'date'],
            ]),
            'drivers' => $request->validate([
                'name' => ['required', 'string', 'max:160'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'],
                'password' => ['required', 'string', 'min:12', 'max:200'], 'employee_code' => ['required', 'string', 'max:30', 'unique:drivers,employee_code'],
                'phone' => ['required', 'string', 'max:25'], 'license_number' => ['required', 'string', 'max:64', 'unique:drivers,license_number'],
                'license_type' => ['required', 'string', 'max:20'], 'license_expires_at' => ['required', 'date'],
                'alamat' => ['nullable', 'string', 'max:5000'],
                'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            ]),
            'containers' => $request->validate([
                'number' => ['required', 'string', 'max:30', 'unique:containers,number'], 'size' => ['required', 'in:20ft,40ft'],
                'current_location' => ['nullable', 'string', 'max:160'],
            ]),
            default => throw new ApiException('Jenis master tidak dikenal.', 'RESOURCE_NOT_FOUND', 404),
        };

        $photoPath = $type === 'drivers' && isset($input['profile_photo'])
            ? $input['profile_photo']->store('drivers', 'public')
            : null;
        unset($input['profile_photo']);

        try {
            $actorRole = $request->user()->role;
            $actorId = $request->user()->id;
            $resource = DB::transaction(function () use ($type, $input, $photoPath, $actorRole, $actorId) {
                return match ($type) {
                    'customers' => Customer::create([
                        ...$input,
                        'code' => strtoupper(trim($input['code'])),
                        'nama_perusahaan' => trim($input['name']),
                        'pic_name' => trim($input['pic_name']),
                        'no_telp' => trim($input['phone']),
                        'alamat_penagihan' => trim($input['billing_address']),
                        'npwp' => $input['tax_number'] ?? null,
                    ]),
                    'units' => Unit::create([
                        ...$input,
                        'code' => strtoupper(trim($input['code'])),
                        'license_plate' => strtoupper(trim($input['license_plate'])),
                        'kode_unit' => strtoupper(trim($input['code'])),
                        'nomor_polisi' => strtoupper(trim($input['license_plate'])),
                        'status' => 'tersedia',
                    ]),
                    'drivers' => tap(Driver::create([
                        'user_id' => User::create([
                            'name' => $input['name'], 'email' => strtolower(trim($input['email'])),
                            'password' => $input['password'], 'no_hp' => $input['phone'], 'role' => 'supir', 'status' => $actorRole === 'super_admin' ? 'active' : 'pending', 'is_active' => $actorRole === 'super_admin',
                            'approved_by' => $actorRole === 'super_admin' ? $actorId : null,
                            'approved_at' => $actorRole === 'super_admin' ? now() : null,
                        ])->id,
                        ...collect($input)->only(['employee_code', 'phone', 'license_number', 'license_type', 'license_expires_at'])->all(),
                        'nomor_sim' => $input['license_number'],
                        'masa_berlaku_sim' => $input['license_expires_at'],
                        'alamat' => $input['alamat'] ?? null,
                        'profile_photo_path' => $photoPath, 'foto_profil' => $photoPath,
                        'status_tugas' => $actorRole === 'super_admin' ? 'standby' : 'nonaktif',
                        'is_active' => $actorRole === 'super_admin',
                    ]), fn ($driver) => $driver->load('user')),
                    'containers' => Container::create([
                        'number' => strtoupper(trim($input['number'])), 'size' => $input['size'],
                        'current_location' => $input['current_location'] ?? null, 'is_active' => true,
                    ]),
                };
            });
        } catch (Throwable $error) {
            if ($photoPath) Storage::disk('public')->delete($photoPath);
            throw $error;
        }

        return response()->json(['data' => $this->present($type, $resource)], 201);
    }

    public function update(Request $request, string $type, int $id)
    {
        $allowedRoles = $type === 'containers' ? ['super_admin'] : ['super_admin', 'admin'];
        abort_unless(in_array($request->user()->role, $allowedRoles, true), 403);
        $model = $this->model($type);
        $target = $model::query()->findOrFail($id);
        $input = match ($type) {
            'customers' => $request->validate([
                'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('customers', 'code')->ignore($id)],
                'name' => ['sometimes', 'required', 'string', 'max:160'], 'billing_address' => ['sometimes', 'required', 'string', 'max:5000'],
                'phone' => ['sometimes', 'required', 'string', 'max:25'], 'pic_name' => ['sometimes', 'required', 'string', 'max:120'], 'email' => ['nullable', 'email', 'max:150'],
                'tax_number' => ['nullable', 'string', 'max:64'], 'is_active' => ['sometimes', 'boolean'],
            ]),
            'units' => $request->validate([
                'code' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('units', 'code')->ignore($id)],
                'license_plate' => ['sometimes', 'required', 'string', 'max:20', 'unique:units,license_plate,'.$id],
                'supported_container_size' => ['sometimes', 'required', 'in:20ft,40ft'],
                'merk' => ['sometimes', 'required', 'string', 'max:80'], 'jenis_kendaraan' => ['sometimes', 'required', 'string', 'max:80'],
                'tahun' => ['sometimes', 'required', 'integer', 'min:1980', 'max:2100'],
                'administrative_status' => ['sometimes', 'required', 'in:active,inactive,retired'],
                'odometer_km' => ['sometimes', 'required', 'integer', 'min:0'],
                'inspection_valid_until' => ['sometimes', 'nullable', 'date'], 'registration_valid_until' => ['sometimes', 'nullable', 'date'],
            ]),
            'drivers' => $request->validate([
                'name' => ['sometimes', 'required', 'string', 'max:160'],
                'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($target->user_id)],
                'password' => ['sometimes', 'nullable', 'string', 'min:8', 'max:200'],
                'employee_code' => ['sometimes', 'nullable', 'string', 'max:30', Rule::unique('drivers', 'employee_code')->ignore($id)],
                'phone' => ['sometimes', 'required', 'string', 'max:25'],
                'license_number' => ['sometimes', 'nullable', 'string', 'max:64', Rule::unique('drivers', 'license_number')->ignore($id)],
                'license_type' => ['sometimes', 'nullable', 'string', 'max:20'],
                'license_expires_at' => ['sometimes', 'nullable', 'date'],
                'alamat' => ['sometimes', 'nullable', 'string', 'max:5000'],
                'is_active' => ['sometimes', 'boolean'],
                'profile_photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
            ]),
            'containers' => $request->validate([
                'number' => ['sometimes', 'required', 'string', 'max:30', Rule::unique('containers', 'number')->ignore($id)],
                'size' => ['sometimes', 'required', 'in:20ft,40ft'], 'condition_status' => ['sometimes', 'required', 'in:good,damaged,under_repair,retired'],
                'current_location' => ['nullable', 'string', 'max:160'], 'is_active' => ['sometimes', 'boolean'],
            ]),
            default => throw new ApiException('Jenis master tidak dikenal.', 'RESOURCE_NOT_FOUND', 404),
        };

        $photo = $type === 'drivers' ? $request->file('profile_photo') : null;
        $newPhotoPath = $photo?->store('drivers', 'public');
        $oldPhotoPath = $type === 'drivers' ? ($target->foto_profil ?: $target->profile_photo_path) : null;
        $actorRole = $request->user()->role;
        unset($input['profile_photo']);
        try {
            $record = DB::transaction(function () use ($model, $id, $type, $input, $newPhotoPath, $actorRole) {
                $record = $model::query()->whereKey($id)->lockForUpdate()->firstOrFail();
                if ($type === 'drivers') {
                    $userChanges = collect($input)->only(['name', 'email', 'password'])->all();
                    if (isset($input['phone'])) {
                        $userChanges['no_hp'] = $input['phone'];
                    }
                    if (array_key_exists('is_active', $input)) {
                        $userChanges['is_active'] = (bool) $input['is_active'];
                        $input['status_tugas'] = $input['is_active'] ? 'standby' : 'nonaktif';
                    }
                    if ($userChanges) {
                        $user = User::query()->whereKey($record->user_id)->lockForUpdate()->firstOrFail();
                        $user->update($actorRole === 'admin' && array_key_exists('password', $userChanges)
                            ? array_merge($userChanges, ['status' => 'pending', 'is_active' => false, 'approved_by' => null, 'approved_at' => null])
                            : $userChanges);
                        if (($actorRole === 'admin' && array_key_exists('password', $userChanges))
                            || (array_key_exists('is_active', $userChanges) && ! $userChanges['is_active'])) {
                            $record->update(['is_active' => false, 'status_tugas' => 'nonaktif']);
                            $user->tokens()->delete();
                        }
                    }
                    unset($input['name'], $input['email'], $input['password']);
                    if ($newPhotoPath) {
                        $input['profile_photo_path'] = $newPhotoPath;
                        $input['foto_profil'] = $newPhotoPath;
                    }
                    if (isset($input['license_number'])) {
                        $input['nomor_sim'] = $input['license_number'];
                    }
                    if (array_key_exists('license_expires_at', $input)) {
                        $input['masa_berlaku_sim'] = $input['license_expires_at'];
                    }
                }
                if ($type === 'units' && isset($input['odometer_km']) && $input['odometer_km'] < $record->odometer_km) {
                    throw new ApiException('Odometer tidak boleh turun melalui perubahan master.', 'ODOMETER_CANNOT_DECREASE', 422);
                }
                foreach (['code', 'number', 'license_plate'] as $field) {
                    if (isset($input[$field])) $input[$field] = strtoupper(trim($input[$field]));
                }
                if ($type === 'customers') {
                    if (isset($input['name'])) $input['nama_perusahaan'] = $input['name'];
                    if (isset($input['phone'])) $input['no_telp'] = $input['phone'];
                    if (isset($input['billing_address'])) $input['alamat_penagihan'] = $input['billing_address'];
                    if (array_key_exists('tax_number', $input)) $input['npwp'] = $input['tax_number'];
                }
                if ($type === 'units') {
                    if (isset($input['code'])) $input['kode_unit'] = $input['code'];
                    if (isset($input['license_plate'])) $input['nomor_polisi'] = $input['license_plate'];
                }
                $record->fill($input)->save();
                return $record;
            });
        } catch (Throwable $error) {
            if ($newPhotoPath) Storage::disk('public')->delete($newPhotoPath);
            throw $error;
        }
        if ($newPhotoPath && $oldPhotoPath) Storage::disk('public')->delete($oldPhotoPath);
        return response()->json(['data' => $this->present($type, $record->fresh($type === 'drivers' ? ['user'] : []))]);
    }

    public function destroy(Request $request, string $type, int $id)
    {
        $allowedRoles = $type === 'containers' ? ['super_admin'] : ['super_admin', 'admin'];
        abort_unless(in_array($request->user()->role, $allowedRoles, true), 403);
        $model = $this->model($type);
        $record = $model::query()->findOrFail($id);
        $inUse = match ($type) {
            'customers' => DB::table('delivery_orders')->where('customer_id', $id)->exists(),
            'units' => DB::table('trips')->where('unit_id', $id)->exists() || DB::table('maintenances')->where('unit_id', $id)->exists(),
            'drivers' => DB::table('trips')->where('driver_id', $id)->exists(),
            'containers' => DB::table('trips')->where('container_id', $id)->exists(),
        };
        if ($inUse) throw new ApiException('Data sudah dipakai transaksi. Nonaktifkan agar histori tetap aman.', 'RESOURCE_IN_USE', 409);

        $photoPath = $type === 'drivers' ? $record->profile_photo_path : null;
        DB::transaction(function () use ($type, $record) {
            if ($type === 'drivers') {
                DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $record->user_id)->delete();
                DB::table('personal_access_tokens')->where('tokenable_type', User::class)->where('tokenable_id', $record->user_id)->delete();
                $record->delete();
                User::query()->whereKey($record->user_id)->delete();
                return;
            }
            $record->delete();
        });
        if ($photoPath) Storage::disk('public')->delete($photoPath);

        return response()->noContent();
    }

    public function uploadPhoto(Request $request, Driver $driver)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        $input = $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:2048']]);
        $path = $input['photo']->store('drivers', 'public');
        $previous = $driver->foto_profil ?: $driver->profile_photo_path;
        $driver->update(['profile_photo_path' => $path, 'foto_profil' => $path]);
        if ($previous) Storage::disk('public')->delete($previous);

        return response()->json(['data' => ['profile_photo_url' => asset('storage/'.ltrim($path, '/'))]]);
    }

    public function photo(Request $request, Driver $driver)
    {
        abort_unless(in_array($request->user()->role, ['super_admin', 'admin'], true), 403);
        abort_unless(($driver->foto_profil || $driver->profile_photo_path) && Storage::disk('public')->exists($driver->foto_profil ?: $driver->profile_photo_path), 404);

        return Storage::disk('public')->response($driver->foto_profil ?: $driver->profile_photo_path);
    }

    private function model(string $type): string
    {
        return match ($type) {
            'customers' => Customer::class, 'units' => Unit::class, 'drivers' => Driver::class, 'containers' => Container::class,
            default => throw new ApiException('Jenis master tidak dikenal.', 'RESOURCE_NOT_FOUND', 404),
        };
    }

    private function present(string $type, mixed $record): array
    {
        return match ($type) {
            'customers' => ['id' => $record->id, 'code' => $record->code, 'name' => $record->name, 'pic_name' => $record->pic_name, 'billing_address' => $record->billing_address, 'phone' => $record->phone, 'email' => $record->email, 'tax_number' => $record->tax_number, 'is_active' => $record->is_active],
            'units' => ['id' => $record->id, 'code' => $record->code, 'kode_unit' => $record->kode_unit ?: $record->code, 'license_plate' => $record->license_plate, 'nomor_polisi' => $record->nomor_polisi ?: $record->license_plate, 'merk' => $record->merk, 'jenis_kendaraan' => $record->jenis_kendaraan, 'tahun' => $record->tahun, 'status' => $record->status, 'supported_container_size' => $record->supported_container_size, 'administrative_status' => $record->administrative_status, 'odometer_km' => $record->odometer_km, 'inspection_valid_until' => $record->inspection_valid_until?->toDateString(), 'registration_valid_until' => $record->registration_valid_until?->toDateString()],
            'drivers' => ['id' => $record->id, 'user_id' => $record->user_id, 'name' => $record->user?->name ?? 'Supir #'.$record->id, 'email' => $record->user?->email ?? '', 'role' => $record->user?->role ?? 'supir', 'status' => $record->user?->status ?? 'pending', 'employee_code' => $record->employee_code, 'phone' => $record->phone, 'license_number' => $record->license_number, 'license_type' => $record->license_type, 'license_expires_at' => ($record->masa_berlaku_sim ?: $record->license_expires_at)?->toDateString(), 'nomor_sim' => $record->nomor_sim ?: $record->license_number, 'masa_berlaku_sim' => ($record->masa_berlaku_sim ?: $record->license_expires_at)?->toDateString(), 'status_tugas' => $record->status_tugas, 'foto_profil' => ($record->foto_profil ?: $record->profile_photo_path) ? asset('storage/'.ltrim($record->foto_profil ?: $record->profile_photo_path, '/')) : null, 'is_active' => $record->is_active],
            'containers' => ['id' => $record->id, 'number' => $record->number, 'size' => $record->size, 'condition_status' => $record->condition_status, 'current_location' => $record->current_location, 'is_active' => $record->is_active],
        };
    }
}
