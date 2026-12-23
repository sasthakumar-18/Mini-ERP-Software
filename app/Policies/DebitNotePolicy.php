<?php

namespace App\Policies;

use App\Models\DebitNote;
use App\Models\User;
use App\Support\CompanyAccess;

class DebitNotePolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, DebitNote $debitNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, DebitNote $debitNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, DebitNote $debitNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, DebitNote $debitNote): bool
    {
        return false;
    }
}
