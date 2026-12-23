<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vendor;
use App\Support\CompanyAccess;

class VendorPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function view(User $user, Vendor $vendor): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, Vendor $vendor): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, Vendor $vendor): bool
    {
        return $this->access->canManageOperations($user);
    }
}
