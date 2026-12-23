<?php

namespace Tests;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected Company $company;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();

        if (! in_array(RefreshDatabase::class, class_uses_recursive(static::class), true)) {
            return;
        }

        if (! Schema::hasTable('companies')) {
            return;
        }

        $this->company = Company::factory()->create();
        $this->user = User::factory()->create();
        $this->company->users()->attach($this->user->id, ['role' => CompanyRole::Admin->value]);

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->actingAs($this->user);
        $this->withSession(['company_id' => $this->company->id]);
        $this->withHeader('X-Company-Id', (string) $this->company->id);
    }

    protected function signOut(): void
    {
        auth()->logout();
        $this->flushSession();
        $this->app['auth']->forgetGuards();
        app(CurrentCompany::class)->clear();
    }

    protected function actingAsRole(CompanyRole $role, ?Company $company = null): User
    {
        $company ??= $this->company;
        $user = User::factory()->create();
        $company->users()->attach($user->id, ['role' => $role->value]);

        app(CurrentCompany::class)->set($company, $user);
        $this->actingAs($user);
        $this->withSession(['company_id' => $company->id]);
        $this->withHeader('X-Company-Id', (string) $company->id);

        return $user;
    }
}
