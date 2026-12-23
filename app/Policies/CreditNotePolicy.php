<?php

namespace App\Policies;

use App\Models\CreditNote;
use App\Models\User;
use App\Support\CompanyAccess;

class CreditNotePolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, CreditNote $creditNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, CreditNote $creditNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, CreditNote $creditNote): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, CreditNote $creditNote): bool
    {
        return false;
    }
}
