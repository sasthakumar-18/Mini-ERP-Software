<?php

namespace App\Policies;

use App\Models\PurchaseReceipt;
use App\Models\User;
use App\Support\CompanyAccess;

class PurchaseReceiptPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, PurchaseReceipt $purchaseReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, PurchaseReceipt $purchaseReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function allocate(User $user, PurchaseReceipt $purchaseReceipt): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, PurchaseReceipt $purchaseReceipt): bool
    {
        return false;
    }
}
