<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use RuntimeException;
use Tests\TestCase;

class CurrentCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_get_and_id_return_the_active_company(): void
    {
        $company = Company::factory()->create();
        $user = User::factory()->create();
        $company->users()->attach($user->id, ['role' => 'admin']);

        $currentCompany = app(CurrentCompany::class);
        $currentCompany->set($company, $user);

        $this->assertTrue($currentCompany->get()?->is($company));
        $this->assertSame($company->id, $currentCompany->id());
        $this->assertSame($user->id, $currentCompany->userId());
    }

    public function test_membership_check_accepts_members_and_rejects_outsiders(): void
    {
        $company = Company::factory()->create();
        $member = User::factory()->create();
        $outsider = User::factory()->create();
        $company->users()->attach($member->id, ['role' => 'cashier']);

        $currentCompany = app(CurrentCompany::class);

        $this->assertTrue($currentCompany->userBelongsTo($member, $company));
        $this->assertFalse($currentCompany->userBelongsTo($outsider, $company));
    }

    public function test_set_rejects_a_user_who_is_not_a_member(): void
    {
        $company = Company::factory()->create();
        $outsider = User::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('The user is not a member of the selected company.');

        app(CurrentCompany::class)->set($company, $outsider);
    }
}
