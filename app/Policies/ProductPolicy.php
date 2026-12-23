<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;
use App\Support\CompanyAccess;

class ProductPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, Product $product): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, Product $product): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function viewInventory(User $user): bool
    {
        return $this->access->canSell($user);
    }

    public function viewLedger(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function adjust(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }
}
