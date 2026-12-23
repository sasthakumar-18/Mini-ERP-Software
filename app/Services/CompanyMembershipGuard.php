<?php

namespace App\Services;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Collection;

class CompanyMembershipGuard
{
    /**
     * Companies where this user is the only remaining admin.
     *
     * @return Collection<int, Company>
     */
    public function companiesWhereUserIsLastAdmin(User $user): Collection
    {
        return $user->companies()
            ->wherePivot('role', CompanyRole::Admin->value)
            ->orderBy('companies.id')
            ->get()
            ->filter(fn (Company $company): bool => $this->adminCount($company) <= 1)
            ->values();
    }

    /**
     * @param  list<array{company_id: int, role: string}>  $memberships
     * @return list<string>
     */
    public function lastAdminRemovalMessages(User $user, array $memberships): array
    {
        $proposedRoles = collect($memberships)->mapWithKeys(
            fn (array $membership): array => [(int) $membership['company_id'] => $membership['role']]
        );

        return $this->companiesWhereUserIsLastAdmin($user)
            ->filter(function (Company $company) use ($proposedRoles): bool {
                return ($proposedRoles->get($company->id) ?? null) !== CompanyRole::Admin->value;
            })
            ->map(fn (Company $company): string => $company->name.' must keep at least one admin.')
            ->values()
            ->all();
    }

    public function isLastAdminOfAnyCompany(User $user): bool
    {
        return $this->companiesWhereUserIsLastAdmin($user)->isNotEmpty();
    }

    private function adminCount(Company $company): int
    {
        return $company->users()
            ->wherePivot('role', CompanyRole::Admin->value)
            ->count();
    }
}
