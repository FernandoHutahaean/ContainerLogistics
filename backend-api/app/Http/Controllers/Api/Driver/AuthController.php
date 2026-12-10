<?php

namespace App\Http\Controllers\Api\Driver;

use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Models\Driver;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Laravel\Sanctum\PersonalAccessToken;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'no_hp' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ], [
            'email.unique' => 'Email sudah digunakan.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak sama.',
        ]);

        $user = DB::transaction(function () use ($input): User {
            $user = User::create([
                'name' => trim($input['name']),
                'email' => strtolower(trim($input['email'])),
                'no_hp' => trim($input['no_hp']),
                'password' => $input['password'],
                'role' => Role::Supir->value,
                'status' => AccountStatus::Pending->value,
                'is_active' => false,
            ]);
            Driver::create([
                'user_id' => $user->id,
                'phone' => $user->no_hp,
                'is_active' => false,
                'status_tugas' => 'standby',
            ]);
            return $user;
        });

        return response()->json([
            'status' => 'pending_approval',
            'message' => 'Pendaftaran berhasil. Menunggu Persetujuan Super Admin.',
            'data' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => $user->role, 'status' => $user->status],
        ], 201);
    }

    public function login(Request $request)
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['required', 'string', 'max:100'],
        ]);
        $user = User::query()->with('driver')->where('email', strtolower(trim($input['email'])))->first();

        if (! $user || ! Hash::check($input['password'], $user->password)) {
            return response()->json(['status' => 'error', 'message' => 'Email atau kata sandi salah.'], 401);
        }
        if ($user->role !== Role::Supir->value) {
            return response()->json(['status' => 'error', 'message' => 'Akun ini bukan akun supir.'], 403);
        }
        if ($user->status === AccountStatus::Pending->value) {
            return response()->json(['status' => 'pending_approval', 'message' => 'Menunggu Persetujuan Super Admin'], 403);
        }
        if ($user->status === AccountStatus::Rejected->value) {
            return response()->json(['status' => 'rejected', 'message' => 'Pendaftaran Anda ditolak. Hubungi Super Admin.'], 403);
        }
        if ($user->status !== AccountStatus::Active->value || ! $user->is_active || ! $user->driver?->is_active) {
            return response()->json(['status' => 'error', 'message' => 'Akun tidak aktif.'], 403);
        }

        $token = $user->createToken($input['device_name'], ['driver:jobs'], now()->addHours(12));
        return response()->json([
            'status' => 'success',
            'message' => 'Login berhasil.',
            'data' => [
                'token' => $token->plainTextToken,
                'token_type' => 'Bearer',
                'user' => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'no_hp' => $user->no_hp, 'role' => $user->role, 'status' => $user->status],
            ],
        ]);
    }

    public function logout(Request $request)
    {
        $token = $request->user()->currentAccessToken();
        if (! $token instanceof PersonalAccessToken || ! $token->can('driver:jobs')) {
            return response()->json(['status' => 'error', 'message' => 'Token aplikasi supir tidak valid.'], 403);
        }
        $token->delete();
        return response()->json(['status' => 'success', 'message' => 'Logout berhasil.', 'data' => null]);
    }

    public function profile(Request $request)
    {
        $user = $request->user()->loadMissing('driver');
        $driver = $user->driver;
        $photoPath = $driver?->foto_profil ?: $driver?->profile_photo_path;

        return response()->json(['status' => 'success', 'message' => 'Berhasil.', 'data' => [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'no_hp' => $user->no_hp,
            'role' => $user->role,
            'status' => $user->status,
            'driver' => $driver ? [
                'id' => $driver->id,
                'nomor_sim' => $driver->nomor_sim ?: $driver->license_number,
                'masa_berlaku_sim' => ($driver->masa_berlaku_sim ?: $driver->license_expires_at)?->toDateString(),
                'alamat' => $driver->alamat,
                'status_tugas' => $driver->status_tugas,
                'foto_profil' => $photoPath ? asset('storage/'.ltrim($photoPath, '/')) : null,
            ] : null,
        ]]);
    }

    public function forgotPassword(Request $request)
    {
        $input = $request->validate(['email' => ['required', 'email', 'max:150']]);
        $user = User::query()->where('email', strtolower(trim($input['email'])))->where('role', Role::Supir->value)->first();
        if ($user) {
            Password::sendResetLink(['email' => $user->email]);
        }
        return response()->json(['status' => 'success', 'message' => 'Jika email terdaftar, instruksi reset kata sandi akan dikirim.']);
    }

    public function resetPassword(Request $request)
    {
        $input = $request->validate([
            'email' => ['required', 'email', 'max:150'],
            'token' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'max:200', 'confirmed'],
        ]);
        $status = Password::reset($input, function (User $user, string $password): void {
            if ($user->role !== Role::Supir->value) {
                return;
            }
            $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
            event(new PasswordReset($user));
        });
        if ($status !== Password::PASSWORD_RESET) {
            return response()->json(['status' => 'error', 'message' => 'Tautan reset tidak valid atau sudah kedaluwarsa.'], 422);
        }
        return response()->json(['status' => 'success', 'message' => 'Kata sandi berhasil diperbarui.']);
    }
}