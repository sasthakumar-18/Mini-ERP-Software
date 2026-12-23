<?php

namespace Tests\Unit;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CompanyRolePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_manage_companies_users_and_operations(): void
    {
        $this->assertTrue($this->user->can('viewAny', Company::class));
        $this->assertTrue($this->user->can('delete', $this->company));
        $this->assertTrue($this->user->can('viewAny', User::class));
        $this->assertFalse($this->user->can('delete', $this->user));
        $this->assertTrue($this->user->can('delete', User::factory()->create()));
        $this->assertTrue($this->user->can('viewAny', Product::class));
        $this->assertTrue($this->user->can('update', SalesInvoice::factory()->create()));
        $this->assertTrue($this->user->can('viewReports'));
    }

    public function test_manager_can_manage_operations_and_cannot_manage_companies_or_users(): void
    {
        $manager = $this->actingAsRole(CompanyRole::Manager);

        $this->assertFalse($manager->can('viewAny', Company::class));
        $this->assertFalse($manager->can('viewAny', User::class));
        $this->assertTrue($manager->can('viewAny', Product::class));
        $this->assertTrue($manager->can('create', Customer::class));
        $this->assertTrue($manager->can('viewAny', SalesInvoice::class));
        $this->assertTrue($manager->can('viewReports'));
        $this->assertTrue($manager->can('adjust', Product::class));
    }

    public function test_cashier_can_sell_and_look_up_customers_only(): void
    {
        $cashier = $this->actingAsRole(CompanyRole::Cashier);
        $invoice = SalesInvoice::factory()->create();
        $customer = Customer::factory()->create();
        $product = Product::factory()->create();

        $this->assertTrue($cashier->can('viewAny', SalesInvoice::class));
        $this->assertTrue($cashier->can('create', SalesInvoice::class));
        $this->assertTrue($cashier->can('view', $invoice));
        $this->assertFalse($cashier->can('update', $invoice));
        $this->assertFalse($cashier->can('cancel', $invoice));
        $this->assertTrue($cashier->can('viewAny', Customer::class));
        $this->assertTrue($cashier->can('view', $customer));
        $this->assertFalse($cashier->can('create', Customer::class));
        $this->assertFalse($cashier->can('viewAny', Product::class));
        $this->assertTrue($cashier->can('viewInventory', Product::class));
        $this->assertFalse($cashier->can('viewLedger', Product::class));
        $this->assertFalse($cashier->can('adjust', Product::class));
        $this->assertFalse($cashier->can('viewReports'));
        $this->assertTrue($cashier->can('viewDashboard'));
        $this->assertFalse($cashier->can('view', $product));
    }
}
