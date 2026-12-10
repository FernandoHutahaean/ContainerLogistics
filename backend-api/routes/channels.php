<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

Broadcast::channel('operations.tracking', function ($user): bool {
    return in_array($user->role, ['super_admin', 'admin'], true);
});

Broadcast::channel('driver.{driverId}', function ($user, $driverId): bool {
    return $user->role === 'supir' && (int) ($user->driver?->id ?? 0) === (int) $driverId;
});

Broadcast::channel('workshop.alerts', function ($user): bool {
    return in_array($user->role, ['super_admin', 'mekanik'], true);
});
