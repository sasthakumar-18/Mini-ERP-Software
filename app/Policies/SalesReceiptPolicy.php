<?php

namespace App\Policies;

use App\Models\SalesReceipt;
use App\Models\User;
use App\Support\CompanyAccess;

class SalesReceiptPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, SalesReceipt $salesReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, SalesReceipt $salesReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function allocate(User $user, SalesReceipt $salesReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, SalesReceipt $salesReceipt): bool
    {
        return false;
    }
}
