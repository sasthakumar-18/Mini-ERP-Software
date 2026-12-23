<?php

namespace App\Policies;

use App\Models\Customer;
use App\Models\User;
use App\Support\CompanyAccess;

class CustomerPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->canSell($user);
    }

    public function view(User $user, Customer $customer): bool
    {
        return $this->access->canSell($user);
    }

    public function create(User $user): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function update(User $user, Customer $customer): bool
    {
        return $this->access->canManageOperations($user);
    }

    public function delete(User $user, Customer $customer): bool
    {
        return $this->access->canManageOperations($user);
    }
}
