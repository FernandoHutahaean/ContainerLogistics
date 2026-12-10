<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class UserManagementController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        $status = $request->query('status', 'all');
        abort_unless(in_array($status, ['all', 'pending', 'active', 'rejected'], true), 404);

        $users = User::query()->with('driver')
            ->whereIn('role', ['admin', 'mekanik', 'supir'])
            ->when($status !== 'all', fn ($query) => $query->where('status', $status))
            ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('name')->paginate(20)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'status' => $status,
            'counts' => User::query()->whereIn('role', ['admin', 'mekanik', 'supir'])
                ->select('status', DB::raw('COUNT(*) as aggregate'))->groupBy('status')->pluck('aggregate', 'status'),
        ]);
    }

    public function store(Request $request)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        $input = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150', 'unique:users,email'],
            'no_hp' => ['required', 'string', 'max:20'],
            'role' => ['required', Rule::in(['admin', 'mekanik'])],
            'password' => ['required', 'string', 'min:12', 'max:200', 'confirmed'],
        ]);

        User::create([
            'name' => trim($input['name']),
            'email' => strtolower(trim($input['email'])),
            'no_hp' => trim($input['no_hp']),
            'password' => $input['password'],
            'role' => $input['role'],
            'status' => 'active',
            'is_active' => true,
            'approved_by' => $request->user()->id,
            'approved_at' => now(),
            'must_change_password' => true,
        ]);

        return redirect()->route('admin.users.index')->with('user_message', 'Akun baru aktif. Pengguna wajib mengganti kata sandi saat masuk pertama kali.');
    }

    public function updateStatus(Request $request, User $user)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        abort_if($user->role === 'super_admin' || $user->is($request->user()), 422, 'Akun Super Admin yang sedang digunakan tidak dapat dinonaktifkan.');
        abort_if($user->status !== 'active', 409, 'Akun pending atau ditolak harus diproses dari Persetujuan Akun.');

        $input = $request->validate(['is_active' => ['required', 'boolean']]);
        $active = (bool) $input['is_active'];
        if (! $active && $user->driver) {
            abort_if($user->driver->trips()->whereNotIn('status', ['completed', 'cancelled', 'failed'])->exists(), 409, 'Supir dengan perjalanan aktif tidak dapat dinonaktifkan.');
        }

        DB::transaction(function () use ($user, $active): void {
            $user->update(['is_active' => $active]);
            if ($user->driver) {
                $user->driver->update(['is_active' => $active]);
            }
            if (! $active) {
                $user->tokens()->delete();
            }
        });

        return redirect()->route('admin.users.index', ['status' => 'active'])->with('user_message', $active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    public function resetPassword(Request $request, User $user)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        abort_if($user->role === 'super_admin', 422, 'Kata sandi Super Admin tidak dapat diatur melalui halaman ini.');
        $input = $request->validate([
            'password' => ['required', 'string', 'min:12', 'max:200', 'confirmed'],
        ]);

        DB::transaction(function () use ($user, $input): void {
            $user->update(['password' => $input['password'], 'must_change_password' => true]);
            $user->tokens()->delete();
        });

        return redirect()->route('admin.users.index')->with('user_message', 'Kata sandi diperbarui. Pengguna harus menggantinya saat masuk berikutnya.');
    }
}
