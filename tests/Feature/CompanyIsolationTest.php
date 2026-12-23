<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class CompanyIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_cannot_see_or_open_another_companys_records(): void
    {
        $records = $this->createRecordsInAnotherCompany();

        $this->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('Other Company Tea');
        $this->get(route('customers.index'))
            ->assertOk()
            ->assertDontSee('Other Company Customer');
        $this->get(route('vendors.index'))
            ->assertOk()
            ->assertDontSee('Other Company Vendor');
        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertDontSee('INV-OTHER-0001');
        $this->get(route('purchases.invoices.index'))
            ->assertOk()
            ->assertDontSee('PUR-OTHER-0001');

        $this->get(route('products.show', $records['product']))->assertNotFound();
        $this->get(route('customers.show', $records['customer']))->assertNotFound();
        $this->get(route('vendors.show', $records['vendor']))->assertNotFound();
        $this->get(route('sales.invoices.show', $records['salesInvoice']))->assertNotFound();
        $this->get(route('purchases.invoices.show', $records['purchaseInvoice']))->assertNotFound();
    }

    public function test_same_product_code_and_customer_email_are_allowed_in_two_companies(): void
    {
        $otherCompany = Company::factory()->create();
        $this->user->companies()->attach($otherCompany->id, ['role' => CompanyRole::Admin->value]);

        $this->postJson(route('products.store'), [
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'unit_price' => '210.00',
            'tax_percent' => '5',
            'opening_stock' => 10,
            'is_active' => true,
        ])->assertOk();
        $this->postJson(route('customers.store'), [
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ])->assertOk();

        $this->switchToCompany($otherCompany);

        $this->postJson(route('products.store'), [
            'code' => 'TEA-500G',
            'name' => 'Northwind Tea 500g',
            'unit_price' => '220.00',
            'tax_percent' => '5',
            'opening_stock' => 4,
            'is_active' => true,
        ])->assertOk();
        $this->postJson(route('customers.store'), [
            'name' => 'Asha Rao North',
            'email' => 'asha@example.com',
        ])->assertOk();

        $this->assertDatabaseHas('products', [
            'company_id' => $this->company->id,
            'code' => 'TEA-500G',
        ]);
        $this->assertDatabaseHas('products', [
            'company_id' => $otherCompany->id,
            'code' => 'TEA-500G',
        ]);
        $this->assertDatabaseHas('customers', [
            'company_id' => $this->company->id,
            'email' => 'asha@example.com',
        ]);
        $this->assertDatabaseHas('customers', [
            'company_id' => $otherCompany->id,
            'email' => 'asha@example.com',
        ]);
    }

    public function test_same_product_code_and_customer_email_are_rejected_twice_in_one_company(): void
    {
        Product::factory()->create(['code' => 'TEA-500G']);
        Customer::factory()->create(['email' => 'asha@example.com']);

        $this->postJson(route('products.store'), [
            'code' => 'TEA-500G',
            'name' => 'Duplicate Tea',
            'unit_price' => '210.00',
            'tax_percent' => '5',
            'opening_stock' => 1,
            'is_active' => true,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'code' => 'The code has already been taken.',
            ]);

        $this->postJson(route('customers.store'), [
            'name' => 'Duplicate Customer',
            'email' => 'asha@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email' => 'The email has already been taken.',
            ]);
    }

    public function test_document_numbers_are_sequential_per_company(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        Queue::fake([SendOrderConfirmation::class]);

        $otherCompany = Company::factory()->create();
        $this->user->companies()->attach($otherCompany->id, ['role' => CompanyRole::Admin->value]);

        $firstCompanyProduct = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->placeSale($firstCompanyProduct, 'first-a@example.com')
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-2026-0001');
        $this->placeSale($firstCompanyProduct, 'second-a@example.com')
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-2026-0002');

        $this->switchToCompany($otherCompany);

        $secondCompanyProduct = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->placeSale($secondCompanyProduct, 'first-b@example.com')
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-2026-0001');
        $this->placeSale($secondCompanyProduct, 'second-b@example.com')
            ->assertCreated()
            ->assertJsonPath('data.invoice_number', 'INV-2026-0002');
    }

    public function test_stock_movements_and_invoices_carry_the_correct_company_id_and_created_by(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 8,
        ]);

        $this->placeSale($product, 'audit@example.com')->assertCreated();

        $invoice = SalesInvoice::query()->firstOrFail();
        $movement = StockMovement::query()->where('type', StockMovementType::Sale)->firstOrFail();

        $this->assertSame($this->company->id, $invoice->company_id);
        $this->assertSame($this->user->id, $invoice->created_by);
        $this->assertSame($this->company->id, $movement->company_id);
        $this->assertSame($this->user->id, $movement->created_by);
        $this->assertDatabaseHas('sales_invoice_items', [
            'sales_invoice_id' => $invoice->id,
            'company_id' => $this->company->id,
        ]);
        $this->assertDatabaseHas('payments', [
            'payable_id' => $invoice->id,
            'company_id' => $this->company->id,
            'created_by' => $this->user->id,
        ]);
    }

    public function test_cashier_cannot_access_purchase_or_user_management(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $this->get(route('purchases.invoices.index'))->assertForbidden();
        $this->get(route('purchases.invoices.create'))->assertForbidden();
        $this->get(route('users.index'))->assertForbidden();
        $this->get(route('users.create'))->assertForbidden();
    }

    public function test_api_returns_403_for_a_company_the_user_does_not_belong_to(): void
    {
        $foreignCompany = Company::factory()->create();

        $this->withHeader('X-Company-Id', (string) $foreignCompany->id)
            ->getJson('/api/products/low-stock')
            ->assertForbidden();
    }

    public function test_queued_job_restores_the_company_context(): void
    {
        $customer = Customer::factory()->create([
            'email' => 'job-context@example.com',
        ]);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create();

        $job = new SendOrderConfirmation($invoice);
        app(CurrentCompany::class)->clear();

        $job->handle();

        $this->assertSame($this->company->id, app(CurrentCompany::class)->id());
        $this->assertSame($this->user->id, app(CurrentCompany::class)->userId());
    }

    public function test_stock_is_separate_for_each_company(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $localProduct = Product::factory()->create([
            'code' => 'TEA-500G',
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $otherProduct = Product::withoutCompanyScope(function () use ($otherCompany, $otherUser): Product {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return Product::factory()->create([
                'code' => 'TEA-500G',
                'unit_price_paise' => 10000,
                'tax_percent' => 0,
                'stock_on_hand' => 20,
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->placeSale($localProduct, 'stock-a@example.com', 3)->assertCreated();

        $this->assertSame(7, $localProduct->fresh()->stock_on_hand);
        $this->assertSame(20, Product::withoutCompanyScope(
            fn (): int => Product::query()->whereKey($otherProduct->id)->value('stock_on_hand')
        ));
        $this->assertSame(1, StockMovement::query()->where('product_id', $localProduct->id)->count());
        $this->assertSame(0, StockMovement::withoutCompanyScope(
            fn (): int => StockMovement::query()->where('product_id', $otherProduct->id)->count()
        ));
    }

    /**
     * @return array{product: Product, customer: Customer, vendor: Vendor, salesInvoice: SalesInvoice, purchaseInvoice: PurchaseInvoice}
     */
    private function createRecordsInAnotherCompany(): array
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $records = Product::withoutCompanyScope(function () use ($otherCompany, $otherUser): array {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            $product = Product::factory()->create([
                'name' => 'Other Company Tea',
            ]);
            $customer = Customer::factory()->create([
                'name' => 'Other Company Customer',
            ]);
            $vendor = Vendor::factory()->create([
                'name' => 'Other Company Vendor',
            ]);
            $salesInvoice = SalesInvoice::factory()->for($customer)->create([
                'invoice_number' => 'INV-OTHER-0001',
            ]);
            $purchaseInvoice = PurchaseInvoice::factory()->for($vendor)->create([
                'invoice_number' => 'PUR-OTHER-0001',
            ]);

            return [
                'product' => $product,
                'customer' => $customer,
                'vendor' => $vendor,
                'salesInvoice' => $salesInvoice,
                'purchaseInvoice' => $purchaseInvoice,
            ];
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        return $records;
    }

    private function switchToCompany(Company $company): void
    {
        app(CurrentCompany::class)->set($company, $this->user);
        $this->actingAs($this->user);
        $this->withSession(['company_id' => $company->id]);
        $this->withHeader('X-Company-Id', (string) $company->id);
    }

    private function placeSale(Product $product, string $email, int $quantity = 1): TestResponse
    {
        return $this->postJson('/api/orders', [
            'customer_email' => $email,
            'customer_name' => 'Isolation Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity],
            ],
            'amount_received' => $product->unit_price_paise * $quantity,
        ]);
    }
}
