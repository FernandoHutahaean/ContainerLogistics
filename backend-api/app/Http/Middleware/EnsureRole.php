<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        if (! $request->user() || ! in_array($request->user()->role, $roles, true)) {
            if (! $request->is('api/*')) {
                abort(403, 'Anda tidak memiliki akses.');
            }

            return response()->json(['status' => 'error', 'message' => 'Anda tidak memiliki akses.', 'code' => 'FORBIDDEN'], 403);
        }

        return $next($request);
    }
}
