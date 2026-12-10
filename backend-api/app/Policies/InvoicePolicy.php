<?php

namespace App\Policies;

use App\Models\Invoice;
use App\Models\User;

class InvoicePolicy
{
    public function viewAny(User $user): bool { return in_array($user->role, ['super_admin', 'admin'], true); }
    public function view(User $user, Invoice $invoice): bool { return $this->viewAny($user); }
    public function create(User $user): bool { return $this->viewAny($user); }
    public function update(User $user, Invoice $invoice): bool { return $this->viewAny($user); }
    public function delete(User $user, Invoice $invoice): bool { return $this->viewAny($user); }
}