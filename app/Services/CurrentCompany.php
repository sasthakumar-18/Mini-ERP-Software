<?php

namespace App\Services;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use RuntimeException;

class CurrentCompany
{
    private ?Company $company = null;

    private ?User $user = null;

    /**
     * Set the active company, optionally with the acting user.
     *
     * When a user is given, membership is always checked against company_user.
     */
    public function set(Company|int $company, User|int|null $user = null): void
    {
        $companyModel = $company instanceof Company
            ? $company
            : Company::query()->find($company);

        if ($companyModel === null) {
            throw (new ModelNotFoundException)->setModel(Company::class, [$company]);
        }

        $userModel = $this->resolveUser($user);

        if ($userModel !== null && ! $this->userBelongsTo($userModel, $companyModel)) {
            throw new RuntimeException('The user is not a member of the selected company.');
        }

        $this->company = $companyModel;
        $this->user = $userModel;
    }

    public function get(): ?Company
    {
        return $this->company;
    }

    public function id(): ?int
    {
        return $this->company?->id;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function userId(): ?int
    {
        return $this->user?->id;
    }

    public function userBelongsTo(User $user, Company|int|null $company = null): bool
    {
        $companyId = match (true) {
            $company instanceof Company => $company->id,
            is_int($company) => $company,
            default => $this->id(),
        };

        if ($companyId === null) {
            return false;
        }

        return $user->companies()
            ->where('companies.id', $companyId)
            ->exists();
    }

    public function clear(): void
    {
        $this->company = null;
        $this->user = null;
    }

    public function requireId(): int
    {
        $companyId = $this->id();

        if ($companyId === null) {
            throw new RuntimeException('An active company is required.');
        }

        return $companyId;
    }

    private function resolveUser(User|int|null $user): ?User
    {
        if ($user === null) {
            return null;
        }

        if ($user instanceof User) {
            return $user;
        }

        $userModel = User::query()->find($user);

        if ($userModel === null) {
            throw (new ModelNotFoundException)->setModel(User::class, [$user]);
        }

        return $userModel;
    }
}
