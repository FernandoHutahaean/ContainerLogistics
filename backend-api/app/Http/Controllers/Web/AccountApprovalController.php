<?php

namespace App\Http\Controllers\Web;

use App\Enums\AccountStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AccountApprovalController extends Controller
{
    public function index(Request $request)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        $query = User::query()->whereIn('role', ['admin', 'mekanik', 'supir']);
        if ($request->is('admin/accounts/*')) {
            $status = $request->query('status', AccountStatus::Pending->value);
            abort_unless(in_array($status, ['pending', 'active', 'rejected', 'all'], true), 404);
            $accounts = (clone $query)
                ->when($status !== 'all', fn ($builder) => $builder->where('status', $status))
                ->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
                ->orderBy('created_at')->paginate(20)->withQueryString();
            return view('admin.accounts.pending', [
                'accounts' => $accounts,
                'pendingCount' => (clone $query)->where('status', AccountStatus::Pending->value)->count(),
                'activeCount' => (clone $query)->where('status', AccountStatus::Active->value)->count(),
                'rejectedCount' => (clone $query)->where('status', AccountStatus::Rejected->value)->count(),
                'status' => $status,
            ]);
        }
        $users = $query->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'active' THEN 1 ELSE 2 END")
            ->orderBy('created_at')->paginate(25);
        return response()->json([
            'status' => 'success',
            'pending_count' => User::query()->where('status', AccountStatus::Pending->value)->count(),
            'data' => $users->getCollection()->map(fn (User $user) => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'no_hp' => $user->no_hp, 'role' => $user->role, 'status' => $user->status,
                'rejection_reason' => $user->rejection_reason, 'created_at' => $user->created_at?->toISOString(),
            ]),
            'meta' => ['current_page' => $users->currentPage(), 'last_page' => $users->lastPage(), 'total' => $users->total()],
        ]);
    }

    public function approve(Request $request, User $user)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        abort_if($user->role === 'super_admin', 422, 'Akun Super Admin tidak melalui persetujuan.');
        $updated = DB::transaction(function () use ($request, $user): User {
            $account = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($account->status !== AccountStatus::Pending->value, 409, 'Hanya akun pending yang dapat disetujui.');
            $account->update([
                'status' => AccountStatus::Active->value,
                'is_active' => true,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejection_reason' => null,
            ]);
            $account->driver()->update(['is_active' => true, 'status_tugas' => 'standby']);
            $account->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => 'account_approved',
                'data' => ['title' => 'Akun Disetujui', 'message' => 'Akun Anda telah disetujui. Silakan masuk.'],
            ]);
            return $account->fresh();
        });
        if ($request->is('admin/*')) {
            return redirect()->route('admin.accounts.pending')->with('approval_message', 'Akun berhasil disetujui.');
        }
        return response()->json(['status' => 'success', 'message' => 'Akun berhasil disetujui.', 'data' => ['id' => $updated->id, 'status' => $updated->status]]);
    }

    public function reject(Request $request, User $user)
    {
        abort_unless($request->user()?->role === 'super_admin', 403);
        $input = $request->validate(['alasan' => ['nullable', 'string', 'max:2000']]);
        abort_if($user->role === 'super_admin', 422, 'Akun Super Admin tidak dapat ditolak.');
        $updated = DB::transaction(function () use ($request, $user, $input): User {
            $account = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            abort_if($account->status !== AccountStatus::Pending->value, 409, 'Hanya akun pending yang dapat ditolak.');
            $account->update([
                'status' => AccountStatus::Rejected->value,
                'is_active' => false,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejection_reason' => $input['alasan'] ?? null,
            ]);
            $account->tokens()->delete();
            $account->driver()->update(['is_active' => false]);
            return $account->fresh();
        });
        if ($request->is('admin/*')) {
            return redirect()->route('admin.accounts.pending')->with('approval_message', 'Pendaftaran ditolak.');
        }
        return response()->json(['status' => 'success', 'message' => 'Pendaftaran ditolak.', 'data' => ['id' => $updated->id, 'status' => $updated->status]]);
    }
}
