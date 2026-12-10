<?php

namespace App\Policies;

use App\Models\DeliveryOrder;
use App\Models\User;

class DeliveryOrderPolicy
{
    public function viewAny(User $user): bool { return in_array($user->role, ['super_admin', 'admin'], true); }
    public function view(User $user, DeliveryOrder $deliveryOrder): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->viewAny($user); }
    public function update(User $user, DeliveryOrder $deliveryOrder): bool { return $this->viewAny($user); }
    public function delete(User $user, DeliveryOrder $deliveryOrder): bool { return $this->viewAny($user); }
}