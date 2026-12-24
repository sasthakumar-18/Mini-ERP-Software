<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_open_company_and_user_management(): void
    {
        $this->get(route('companies.index'))->assertOk();
        $this->get(route('users.index'))->assertOk();
        $this->get(route('products.index'))->assertOk();
        $this->get(route('reports.index'))->assertOk();
    }

    public function test_manager_can_open_operational_modules_and_cannot_manage_companies_or_users(): void
    {
        $this->actingAsRole(CompanyRole::Manager);

        $this->get(route('products.index'))->assertOk();
        $this->get(route('customers.index'))->assertOk();
        $this->get(route('vendors.index'))->assertOk();
        $this->get(route('sales.invoices.index'))->assertOk();
        $this->get(route('purchases.invoices.index'))->assertOk();
        $this->get(route('inventory.index'))->assertOk();
        $this->get(route('reports.index'))->assertOk();
        $this->get(route('companies.index'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_cashier_can_create_and_view_sales_invoices_and_look_up_customers(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $customer = Customer::factory()->create();
        $invoice = SalesInvoice::factory()->create();

        $this->get(route('dashboard'))->assertOk()->assertDontSee('Create Purchase');
        $this->get(route('sales.invoices.index'))->assertOk();
        $this->get(route('sales.invoices.create'))->assertOk();
        $this->get(route('sales.invoices.show', $invoice))->assertOk();
        $this->get(route('customers.index'))->assertOk();
        $this->get(route('customers.show', $customer))->assertOk();
        $this->get(route('inventory.index'))->assertOk();
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function cashierForbiddenRoutes(): array
    {
        return [
            'products' => ['products.index'],
            'vendors' => ['vendors.index'],
            'purchases' => ['purchases.invoices.index'],
            'credit notes' => ['sales.credit-notes.index'],
            'sales receipts' => ['sales.receipts.index'],
            'purchase receipts' => ['purchases.receipts.index'],
            'debit notes' => ['purchases.debit-notes.index'],
            'reports' => ['reports.index'],
            'companies' => ['companies.index'],
            'users' => ['users.index'],
            'stock ledger' => ['inventory.ledger'],
            'stock adjustment' => ['inventory.adjustments.create'],
            'new customer' => ['customers.create'],
        ];
    }

    #[DataProvider('cashierForbiddenRoutes')]
    public function test_cashier_is_forbidden_from_operational_management_routes(string $route): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $this->get(route($route))->assertForbidden();
    }

    public function test_cashier_cannot_edit_or_cancel_a_sales_invoice(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $invoice = SalesInvoice::factory()->create();
        $product = Product::factory()->create();

        $this->get(route('sales.invoices.edit', $invoice))->assertForbidden();
        $this->post(route('sales.invoices.cancel', $invoice), [
            'cancel_reason' => 'Customer request',
        ])->assertForbidden();
        $this->get(route('products.show', $product))->assertForbidden();
    }
}
