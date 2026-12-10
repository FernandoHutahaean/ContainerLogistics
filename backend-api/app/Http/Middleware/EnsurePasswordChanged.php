<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePasswordChanged
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user || ! $user->must_change_password || $request->routeIs('password.first-login*', 'logout')) {
            return $next($request);
        }

        if ($request->is('api/*')) {
            return response()->json([
                'status' => 'password_change_required',
                'message' => 'Ganti kata sandi sebelum menggunakan aplikasi.',
            ], 403);
        }

        return redirect()->route('password.first-login');
    }
}
