<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_create_a_user_with_company_roles(): void
    {
        $response = $this->post(route('users.store'), [
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'is_active' => '1',
            'memberships' => [
                ['company_id' => $this->company->id, 'role' => CompanyRole::Cashier->value],
            ],
        ]);

        $user = User::query()->where('email', 'asha@example.com')->first();

        $response->assertRedirect(route('users.show', $user));
        $this->assertNotNull($user);
        $this->assertTrue($user->is_active);
        $this->assertTrue(Hash::check('password', $user->password));
        $this->assertDatabaseHas('company_user', [
            'company_id' => $this->company->id,
            'user_id' => $user->id,
            'role' => CompanyRole::Cashier->value,
        ]);
    }

    public function test_admin_can_update_a_user_assignment(): void
    {
        $user = User::factory()->create(['name' => 'Old Name']);
        $this->company->users()->attach($user->id, ['role' => CompanyRole::Cashier->value]);

        $this->put(route('users.update', $user), [
            'name' => 'New Name',
            'email' => $user->email,
            'is_active' => '1',
            'memberships' => [
                ['company_id' => $this->company->id, 'role' => CompanyRole::Manager->value],
            ],
        ])->assertRedirect(route('users.show', $user));

        $this->assertSame('New Name', $user->fresh()->name);
        $this->assertDatabaseHas('company_user', [
            'company_id' => $this->company->id,
            'user_id' => $user->id,
            'role' => CompanyRole::Manager->value,
        ]);
    }

    public function test_last_admin_of_a_company_cannot_be_removed(): void
    {
        $this->from(route('users.edit', $this->user))
            ->put(route('users.update', $this->user), [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'is_active' => '1',
                'memberships' => [
                    ['company_id' => $this->company->id, 'role' => CompanyRole::Manager->value],
                ],
            ])
            ->assertRedirect(route('users.edit', $this->user))
            ->assertSessionHasErrors([
                'memberships' => $this->company->name.' must keep at least one admin.',
            ]);

        $this->assertDatabaseHas('company_user', [
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'role' => CompanyRole::Admin->value,
        ]);
    }

    public function test_admin_role_can_be_changed_when_another_admin_remains(): void
    {
        $otherAdmin = User::factory()->create();
        $this->company->users()->attach($otherAdmin->id, ['role' => CompanyRole::Admin->value]);

        $this->put(route('users.update', $otherAdmin), [
            'name' => $otherAdmin->name,
            'email' => $otherAdmin->email,
            'is_active' => '1',
            'memberships' => [
                ['company_id' => $this->company->id, 'role' => CompanyRole::Manager->value],
            ],
        ])->assertRedirect(route('users.show', $otherAdmin));

        $this->assertDatabaseHas('company_user', [
            'company_id' => $this->company->id,
            'user_id' => $otherAdmin->id,
            'role' => CompanyRole::Manager->value,
        ]);
    }

    public function test_last_admin_membership_cannot_be_removed_while_keeping_another_company(): void
    {
        $otherCompany = Company::factory()->create();
        $otherCompany->users()->attach($this->user->id, ['role' => CompanyRole::Manager->value]);

        $this->from(route('users.edit', $this->user))
            ->put(route('users.update', $this->user), [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'is_active' => '1',
                'memberships' => [
                    ['company_id' => $otherCompany->id, 'role' => CompanyRole::Manager->value],
                ],
            ])
            ->assertRedirect(route('users.edit', $this->user))
            ->assertSessionHasErrors([
                'memberships' => $this->company->name.' must keep at least one admin.',
            ]);

        $this->assertDatabaseHas('company_user', [
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'role' => CompanyRole::Admin->value,
        ]);
    }

    public function test_user_cannot_deactivate_their_own_account(): void
    {
        $this->from(route('users.edit', $this->user))
            ->put(route('users.update', $this->user), [
                'name' => $this->user->name,
                'email' => $this->user->email,
                'is_active' => '0',
                'memberships' => [
                    ['company_id' => $this->company->id, 'role' => CompanyRole::Admin->value],
                ],
            ])
            ->assertRedirect(route('users.edit', $this->user))
            ->assertSessionHasErrors([
                'is_active' => 'You cannot deactivate your own account.',
            ]);

        $this->assertTrue($this->user->fresh()->is_active);

        $this->from(route('users.show', $this->user))
            ->post(route('users.deactivate', $this->user))
            ->assertRedirect(route('users.show', $this->user))
            ->assertSessionHas('error', 'You cannot deactivate your own account.');

        $this->assertTrue($this->user->fresh()->is_active);
    }

    public function test_last_admin_cannot_be_deactivated_or_deleted(): void
    {
        $admin = User::factory()->create();
        $otherCompany = Company::factory()->create();
        $otherCompany->users()->attach($admin->id, ['role' => CompanyRole::Admin->value]);

        $this->from(route('users.show', $admin))
            ->post(route('users.deactivate', $admin))
            ->assertRedirect(route('users.show', $admin))
            ->assertSessionHas('error', 'This user is the last admin of a company and cannot be deactivated.');

        $this->assertTrue($admin->fresh()->is_active);

        $this->from(route('users.show', $admin))
            ->delete(route('users.destroy', $admin))
            ->assertRedirect(route('users.show', $admin))
            ->assertSessionHas('error', 'This user is the last admin of a company and cannot be deleted.');

        $this->assertModelExists($admin);
    }

    public function test_admin_can_deactivate_and_activate_another_user(): void
    {
        $user = User::factory()->create();
        $this->company->users()->attach($user->id, ['role' => CompanyRole::Cashier->value]);

        $this->post(route('users.deactivate', $user))
            ->assertRedirect(route('users.show', $user));

        $this->assertFalse($user->fresh()->is_active);

        $this->post(route('users.activate', $user))
            ->assertRedirect(route('users.show', $user));

        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_cannot_delete_their_own_account(): void
    {
        $this->delete(route('users.destroy', $this->user))->assertForbidden();

        $this->assertModelExists($this->user);
    }

    public function test_user_without_created_records_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $this->company->users()->attach($user->id, ['role' => CompanyRole::Cashier->value]);

        $this->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.index'));

        $this->assertModelMissing($user);
    }

    public function test_user_who_created_records_cannot_be_deleted(): void
    {
        $user = User::factory()->create();
        $this->company->users()->attach($user->id, ['role' => CompanyRole::Manager->value]);
        app(CurrentCompany::class)->set($this->company, $user);
        Product::factory()->create();
        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->from(route('users.show', $user))
            ->delete(route('users.destroy', $user))
            ->assertRedirect(route('users.show', $user))
            ->assertSessionHas('error', 'This user has created records and cannot be deleted. Deactivate the account instead.');

        $this->assertModelExists($user);
    }

    public function test_user_create_requires_name_email_password_and_assignment(): void
    {
        $this->from(route('users.create'))
            ->post(route('users.store'), [])
            ->assertRedirect(route('users.create'))
            ->assertSessionHasErrors([
                'name' => 'The name field is required.',
                'email' => 'The email field is required.',
                'password' => 'The password field is required.',
                'memberships' => 'The memberships field is required.',
            ]);
    }

    public function test_manager_cannot_manage_users(): void
    {
        $this->actingAsRole(CompanyRole::Manager);

        $this->get(route('users.create'))->assertForbidden();
        $this->post(route('users.store'), [
            'name' => 'Blocked User',
            'email' => 'blocked@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'memberships' => [
                ['company_id' => $this->company->id, 'role' => CompanyRole::Cashier->value],
            ],
        ])->assertForbidden();
    }
}
