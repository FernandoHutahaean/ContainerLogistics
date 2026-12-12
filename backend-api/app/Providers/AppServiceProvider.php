<?php

namespace App\Providers;

use App\Models\DeliveryOrder;
use App\Models\Invoice;
use App\Models\Maintenance;
use App\Policies\DeliveryOrderPolicy;
use App\Policies\InvoicePolicy;
use App\Policies\MaintenancePolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
        Gate::policy(DeliveryOrder::class, DeliveryOrderPolicy::class);
        Gate::policy(Maintenance::class, MaintenancePolicy::class);
        Gate::policy(Invoice::class, InvoicePolicy::class);
        RateLimiter::for('driver-login', function (Request $request) {
            $identity = strtolower((string) $request->input('email'));
            return Limit::perMinute(5)->by($request->ip().'|'.hash('sha256', $identity));
        });
        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(120)->by((string) ($request->user()?->id ?? $request->ip()));
        });
        RateLimiter::for('locations', function (Request $request) {
            return Limit::perMinute(30)->by((string) ($request->user()?->id ?? $request->ip()));
        });
    }
}