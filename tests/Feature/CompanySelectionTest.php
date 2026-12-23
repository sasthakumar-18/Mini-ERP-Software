<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanySelectionTest extends TestCase
{
    use RefreshDatabase;

    public function test_selection_page_is_skipped_when_the_user_has_one_company(): void
    {
        $this->get(route('companies.select'))
            ->assertRedirect(route('dashboard'));

        $this->assertSame($this->company->id, session('company_id'));
    }

    public function test_user_can_select_a_company_they_belong_to(): void
    {
        $otherCompany = Company::factory()->create(['name' => 'Northwind']);
        $this->user->companies()->attach($otherCompany->id, ['role' => 'manager']);
        $this->flushSession();
        $this->actingAs($this->user);

        $this->get(route('dashboard'))
            ->assertRedirect(route('companies.select'));

        $this->post(route('companies.select.store'), [
            'company_id' => $otherCompany->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame($otherCompany->id, session('company_id'));
        $this->assertSame($otherCompany->id, app(CurrentCompany::class)->id());
    }

    public function test_user_cannot_select_a_company_they_do_not_belong_to(): void
    {
        $foreignCompany = Company::factory()->create();

        $this->from(route('companies.select'))
            ->post(route('companies.select.store'), [
                'company_id' => $foreignCompany->id,
            ])
            ->assertRedirect(route('companies.select'))
            ->assertSessionHasErrors('company_id');

        $this->assertSame($this->company->id, session('company_id'));
    }

    public function test_session_company_without_membership_is_rejected(): void
    {
        $foreignCompany = Company::factory()->create();
        $this->withSession(['company_id' => $foreignCompany->id]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('companies.select'));

        $this->assertNull(session('company_id'));
    }

    public function test_user_can_switch_company_from_the_top_bar(): void
    {
        $otherCompany = Company::factory()->create(['name' => 'Southwind']);
        $this->user->companies()->attach($otherCompany->id, ['role' => 'cashier']);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Southwind')
            ->assertSee('id="company-switcher-select"', false)
            ->assertSee('id="company-switcher"', false);

        $this->post(route('companies.switch'), [
            'company_id' => $otherCompany->id,
        ])->assertRedirect(route('dashboard'));

        $this->assertSame($otherCompany->id, session('company_id'));

        $this->get(route('products.index'))
            ->assertForbidden();
    }

    public function test_inactive_company_cannot_stay_selected(): void
    {
        $this->company->update(['is_active' => false]);

        $this->get(route('dashboard'))
            ->assertRedirect(route('companies.select'));
    }

    public function test_user_without_an_active_company_sees_the_selection_page(): void
    {
        $user = User::factory()->create();
        $this->flushSession();
        $this->actingAs($user);
        app(CurrentCompany::class)->clear();

        $this->get(route('companies.select'))
            ->assertOk()
            ->assertSee('not assigned to an active company');
    }
}
