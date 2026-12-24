<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->signOut();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_login_page_is_shown_to_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in')
            ->assertSee('Store Order and inventory Mini System')
            ->assertSee('Email')
            ->assertSee('Password');
    }

    public function test_user_with_one_company_is_signed_in_and_sent_to_the_dashboard(): void
    {
        $this->post(route('login'), [
            'email' => $this->user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($this->user);
        $this->assertSame($this->company->id, session('company_id'));

        $this->get(route('dashboard'))->assertOk();
    }

    public function test_user_with_two_companies_is_sent_to_the_company_selection_page(): void
    {
        $otherCompany = Company::factory()->create(['name' => 'Second Company']);
        $this->user->companies()->attach($otherCompany->id, ['role' => 'manager']);

        $this->post(route('login'), [
            'email' => $this->user->email,
            'password' => 'password',
        ])->assertRedirect(route('companies.select'));

        $this->assertAuthenticatedAs($this->user);
        $this->assertNull(session('company_id'));

        $this->get(route('companies.select'))
            ->assertOk()
            ->assertSee('Second Company')
            ->assertSee($this->company->name);
    }

    public function test_invalid_credentials_are_rejected(): void
    {
        $this->from(route('login'))
            ->post(route('login'), [
                'email' => $this->user->email,
                'password' => 'wrong-password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_sign_in(): void
    {
        $user = User::factory()->inactive()->create();
        $this->company->users()->attach($user->id, ['role' => 'cashier']);

        $this->from(route('login'))
            ->post(route('login'), [
                'email' => $user->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_user_can_sign_out(): void
    {
        $this->actingAs($this->user);
        $this->withSession(['company_id' => $this->company->id]);

        $this->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }
}
