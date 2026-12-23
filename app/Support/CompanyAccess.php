<?php

namespace App\Support;

use App\Enums\CompanyRole;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Support\Facades\Auth;

class CompanyAccess
{
    public function __construct(private CurrentCompany $currentCompany) {}

    public function role(?User $user = null): ?CompanyRole
    {
        $user ??= $this->currentCompany->user();

        if (! $user instanceof User) {
            $authenticated = Auth::user();
            $user = $authenticated instanceof User ? $authenticated : null;
        }

        $companyId = $this->currentCompany->id();

        if ($user === null || $companyId === null) {
            return null;
        }

        return $user->roleForCompany($companyId);
    }

    public function isAdmin(?User $user = null): bool
    {
        return $this->role($user)?->canManageCompaniesAndUsers() ?? false;
    }

    public function canManageOperations(?User $user = null): bool
    {
        return $this->role($user)?->canManageOperations() ?? false;
    }

    public function canSell(?User $user = null): bool
    {
        return $this->role($user)?->canSell() ?? false;
    }

    public function isCashier(?User $user = null): bool
    {
        return $this->role($user) === CompanyRole::Cashier;
    }
}
