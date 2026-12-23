<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Jobs\SendOrderConfirmation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_a_token_and_the_users_companies(): void
    {
        $this->signOut();

        $response = $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ]);

        $response->assertOk()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('companies.0.id', $this->company->id)
            ->assertJsonPath('companies.0.name', $this->company->name)
            ->assertJsonPath('companies.0.code', $this->company->code)
            ->assertJsonPath('companies.0.role', CompanyRole::Admin->value);

        $this->assertNotEmpty($response->json('token'));
        $this->assertDatabaseCount('personal_access_tokens', 1);
    }

    public function test_login_rejects_invalid_credentials(): void
    {
        $this->signOut();

        $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => 'wrong-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email' => 'These credentials do not match our records.',
            ]);
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->signOut();

        $this->postJson('/api/login', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email' => 'The email field is required.',
                'password' => 'The password field is required.',
            ]);
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $this->signOut();
        $this->user->update(['is_active' => false]);

        $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email' => 'These credentials do not match our records.',
            ]);
    }

    public function test_logout_revokes_the_current_token(): void
    {
        $this->signOut();

        $token = $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ])->json('token');

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('message', 'Logged out.');

        $this->assertSame(0, PersonalAccessToken::query()->count());

        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->withHeader('X-Company-Id', (string) $this->company->id)
            ->getJson('/api/products/low-stock')
            ->assertUnauthorized();
    }

    public function test_assignment_endpoints_require_authentication(): void
    {
        $this->signOut();

        $this->postJson('/api/orders', [])->assertUnauthorized();
        $this->getJson('/api/customers/asha@example.com/orders')->assertUnauthorized();
        $this->getJson('/api/products/low-stock')->assertUnauthorized();
    }

    public function test_token_request_without_company_header_is_forbidden(): void
    {
        $this->signOut();

        $token = $this->user->createToken('api')->plainTextToken;

        $this->withoutHeader('X-Company-Id')
            ->withToken($token)
            ->getJson('/api/products/low-stock')
            ->assertForbidden();
    }

    public function test_user_who_is_not_a_member_receives_403(): void
    {
        $otherCompany = Company::factory()->create();

        $this->withHeader('X-Company-Id', (string) $otherCompany->id)
            ->getJson('/api/products/low-stock')
            ->assertForbidden();
    }

    public function test_session_company_is_used_when_the_ui_calls_the_api_without_a_token(): void
    {
        $product = Product::factory()->create([
            'name' => 'Session Low Stock',
            'stock_on_hand' => 1,
            'reorder_level' => null,
        ]);

        $this->withoutHeader('X-Company-Id')
            ->withHeader('Referer', rtrim((string) config('app.url'), '/').'/sales/invoices/create')
            ->getJson('/api/products/low-stock')
            ->assertOk()
            ->assertJsonPath('data.0.id', $product->id);
    }

    public function test_customer_orders_from_another_company_return_404(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $customer = Customer::withoutCompanyScope(function () use ($otherCompany, $otherUser): Customer {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return Customer::factory()->create([
                'email' => 'other-company@example.com',
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->getJson('/api/customers/'.urlencode($customer->email).'/orders')
            ->assertNotFound();
    }

    public function test_low_stock_does_not_include_another_companys_products(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        Product::withoutCompanyScope(function () use ($otherCompany, $otherUser): void {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            Product::factory()->create([
                'name' => 'Other Company Low Stock',
                'stock_on_hand' => 1,
                'reorder_level' => null,
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->getJson('/api/products/low-stock')
            ->assertOk()
            ->assertJsonMissing(['name' => 'Other Company Low Stock']);
    }

    public function test_order_rejects_a_product_from_another_company(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $product = Product::withoutCompanyScope(function () use ($otherCompany, $otherUser): Product {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return Product::factory()->create([
                'stock_on_hand' => 10,
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->postJson('/api/orders', [
            'customer_email' => 'asha@example.com',
            'customer_name' => 'Asha Rao',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 25000,
        ])->assertNotFound();
    }

    public function test_token_can_place_an_order_when_the_company_header_is_sent(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->signOut();

        $token = $this->postJson('/api/login', [
            'email' => $this->user->email,
            'password' => 'password',
        ])->json('token');

        $this->withToken($token)
            ->withHeader('X-Company-Id', (string) $this->company->id)
            ->postJson('/api/orders', [
                'customer_email' => 'token-buyer@example.com',
                'customer_name' => 'Token Buyer',
                'items' => [
                    ['product_id' => $product->id, 'quantity' => 1],
                ],
                'amount_received' => 10000,
            ])
            ->assertCreated()
            ->assertJsonPath('data.customer.email', 'token-buyer@example.com');
    }
}
