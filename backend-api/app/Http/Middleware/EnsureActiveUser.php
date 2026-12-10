<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return response()->json(['status' => 'error', 'message' => 'Akun tidak aktif.', 'code' => 'ACCOUNT_INACTIVE'], 403);
        }

        if ($user->status !== 'active') {
            if ($request->is('api/*')) {
                return response()->json($user->status === 'pending'
                    ? ['status' => 'pending_approval', 'message' => 'Menunggu Persetujuan Super Admin']
                    : ['status' => 'rejected', 'message' => 'Pendaftaran Anda ditolak. Hubungi Super Admin.'], 403);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            return redirect()->route('login')->with('account_status', $user->status);
        }

        if (! $user->is_active || ($user->role === 'supir' && $user->driver && ! $user->driver->is_active)) {
            if ($request->is('api/*')) {
                return response()->json(['status' => 'error', 'message' => 'Akun tidak aktif.', 'code' => 'ACCOUNT_INACTIVE'], 403);
            }
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            return redirect()->route('login')->with('account_status', 'inactive');
        }
        return $next($request);
    }
}