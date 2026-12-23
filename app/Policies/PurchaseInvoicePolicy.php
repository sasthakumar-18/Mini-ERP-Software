<?php

namespace App\Policies;

use App\Models\PurchaseInvoice;
use App\Models\User;
use App\Support\CompanyAccess;

class PurchaseInvoicePolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, PurchaseInvoice $purchaseInvoice): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, PurchaseInvoice $purchaseInvoice): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function cancel(User $user, PurchaseInvoice $purchaseInvoice): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, PurchaseInvoice $purchaseInvoice): bool
    {
        return false;
    }
}
