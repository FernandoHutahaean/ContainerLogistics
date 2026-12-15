<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->append(\App\Http\Middleware\RequestId::class);
        $middleware->statefulApi();
        $middleware->alias([
            'active.user' => \App\Http\Middleware\EnsureActiveUser::class,
            'password.changed' => \App\Http\Middleware\EnsurePasswordChanged::class,
            'abilities' => \Laravel\Sanctum\Http\Middleware\CheckAbilities::class,
            'ability' => \Laravel\Sanctum\Http\Middleware\CheckForAnyAbility::class,
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport([\App\Support\ApiException::class]);
        $exceptions->render(function (\App\Support\ApiException $exception, \Illuminate\Http\Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            $payload = [
                'status' => 'error',
                'message' => $exception->getMessage(),
                'code' => $exception->errorCode,
                'errors' => (object) array_diff_key($exception->details, ['missing' => true]),
                'request_id' => $request->attributes->get('request_id'),
            ];
            if (isset($exception->details['missing'])) {
                $payload['missing'] = $exception->details['missing'];
            }
            return response()->json($payload, $exception->status);
        });
        $exceptions->render(function (\Illuminate\Validation\ValidationException $exception, \Illuminate\Http\Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }
            return response()->json([
                'message' => 'Data tidak valid.',
                'code' => 'VALIDATION_FAILED',
                'errors' => $exception->errors(),
                'request_id' => $request->attributes->get('request_id'),
            ], 422);
        });
    })->create();
