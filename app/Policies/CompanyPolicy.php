<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;
use App\Support\CompanyAccess;

class CompanyPolicy
{
    public function __construct(private CompanyAccess $access) {}

    public function viewAny(User $user): bool
    {
        return $this->access->isAdmin($user);
    }

    public function view(User $user, Company $company): bool
    {
        return $this->access->isAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->access->isAdmin($user);
    }

    public function update(User $user, Company $company): bool
    {
        return $this->access->isAdmin($user);
    }

    public function delete(User $user, Company $company): bool
    {
        return $this->access->isAdmin($user);
    }
}
