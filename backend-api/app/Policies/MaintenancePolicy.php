<?php

namespace App\Policies;

use App\Models\Maintenance;
use App\Models\User;

class MaintenancePolicy
{
    public function viewAny(User $user): bool { return in_array($user->role, ['super_admin', 'mekanik'], true); }
    public function view(User $user, Maintenance $maintenance): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->viewAny($user); }
    public function update(User $user, Maintenance $maintenance): bool { return $this->viewAny($user); }
    public function delete(User $user, Maintenance $maintenance): bool { return $this->viewAny($user); }
}