<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_company_and_is_assigned_as_admin(): void
    {
        $response = $this->post(route('companies.store'), [
            'name' => 'Northwind Traders',
            'code' => 'north',
            'email' => 'ops@northwind.test',
        ]);

        $company = Company::query()->where('code', 'NORTH')->first();

        $response->assertRedirect(route('companies.show', $company));
        $this->assertNotNull($company);
        $this->assertTrue($company->is_active);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $company->id,
            'user_id' => $this->user->id,
            'role' => CompanyRole::Admin->value,
        ]);
    }

    public function test_admin_can_update_a_company(): void
    {
        $this->put(route('companies.update', $this->company), [
            'name' => 'Renamed Company',
            'code' => $this->company->code,
        ])->assertRedirect(route('companies.show', $this->company));

        $this->assertSame('Renamed Company', $this->company->fresh()->name);
    }

    public function test_admin_can_deactivate_and_activate_a_company(): void
    {
        $company = Company::factory()->create(['name' => 'Southwind']);

        $this->post(route('companies.deactivate', $company))
            ->assertRedirect(route('companies.show', $company));

        $this->assertFalse($company->fresh()->is_active);

        $this->post(route('companies.activate', $company))
            ->assertRedirect(route('companies.show', $company));

        $this->assertTrue($company->fresh()->is_active);
    }

    public function test_deactivating_the_current_company_sends_the_admin_to_company_selection(): void
    {
        $this->post(route('companies.deactivate', $this->company))
            ->assertRedirect(route('companies.select'));

        $this->assertFalse($this->company->fresh()->is_active);
        $this->assertNull(session('company_id'));
    }

    public function test_admin_can_soft_delete_a_company(): void
    {
        $company = Company::factory()->create(['name' => 'Disposable Co']);

        $this->delete(route('companies.destroy', $company))
            ->assertRedirect(route('companies.index'));

        $this->assertSoftDeleted($company);
    }

    public function test_company_create_requires_name_and_code(): void
    {
        $this->from(route('companies.create'))
            ->post(route('companies.store'), [])
            ->assertRedirect(route('companies.create'))
            ->assertSessionHasErrors([
                'name' => 'The name field is required.',
                'code' => 'The code field is required.',
            ]);
    }

    public function test_manager_cannot_manage_companies(): void
    {
        $this->actingAsRole(CompanyRole::Manager);

        $this->get(route('companies.create'))->assertForbidden();
        $this->post(route('companies.store'), [
            'name' => 'Blocked Co',
            'code' => 'BLOCK',
        ])->assertForbidden();
        $this->post(route('companies.deactivate', $this->company))->assertForbidden();
        $this->delete(route('companies.destroy', $this->company))->assertForbidden();
    }

    public function test_company_list_escapes_html_in_the_name(): void
    {
        Company::factory()->create([
            'name' => '<script>alert("xss")</script>',
            'code' => 'XSS-CO',
        ]);

        $content = $this->get(route('companies.index'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString('<script>alert("xss")</script>', $content);
    }
}
