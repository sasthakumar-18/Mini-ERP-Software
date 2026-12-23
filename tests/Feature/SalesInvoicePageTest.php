<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesInvoicePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_sales_invoice_page_renders_the_bill_form(): void
    {
        Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'is_active' => true,
        ]);

        $this->get(route('sales.invoices.create'))
            ->assertOk()
            ->assertSee('New Sales Invoice')
            ->assertSee('Customer email')
            ->assertSee('Add Line Item')
            ->assertSee('Show less stock products')
            ->assertSee('Total QTY')
            ->assertSee('Available Qty')
            ->assertSee('Generate Bill')
            ->assertSee('Close')
            ->assertSee(route('sales.invoices.index'), false)
            ->assertSee('Unpaid')
            ->assertSee('Paid')
            ->assertSee('Payment Mode')
            ->assertSee('Order Summary')
            ->assertDontSee('Scan or type product code')
            ->assertSee('Assam Tea 500g');
    }

    public function test_preview_returns_server_subtotal_tax_and_grand_total(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 1999,
            'tax_percent' => 18,
            'stock_on_hand' => 5,
        ]);

        $this->postJson('/api/orders/preview', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 2500,
        ])->assertOk()
            ->assertJsonPath('data.subtotal_paise', 1999)
            ->assertJsonPath('data.tax_paise', 360)
            ->assertJsonPath('data.round_off_paise', 41)
            ->assertJsonPath('data.grand_total_paise', 2400)
            ->assertJsonPath('data.balance_returned_paise', 100)
            ->assertJsonPath('data.change_denominations.notes.0.denomination_rupees', 1)
            ->assertJsonPath('data.lines.0.line_total_paise', 2359);
    }

    public function test_manager_preview_uses_an_overridden_rate(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->postJson('/api/orders/preview', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price_paise' => 8000],
            ],
        ])->assertOk()
            ->assertJsonPath('data.subtotal_paise', 16000)
            ->assertJsonPath('data.grand_total_paise', 16000)
            ->assertJsonPath('data.lines.0.unit_price_paise', 8000);
    }

    public function test_cashier_preview_returns_422_when_the_rate_is_changed(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->actingAsRole(CompanyRole::Cashier);

        $this->postJson('/api/orders/preview', [
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_price_paise' => 8000],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.unit_price_paise'])
            ->assertJsonPath('errors', [
                'items.0.unit_price_paise' => ['Only managers can change the rate.'],
            ]);
    }

    public function test_preview_returns_422_when_items_are_missing(): void
    {
        $this->postJson('/api/orders/preview', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    public function test_edit_page_renders_the_add_page_layout_with_rate_tax_and_totals(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'unit_price_paise' => 10000,
            'tax_percent' => 18,
            'stock_on_hand' => 8,
        ]);
        $invoice = SalesInvoice::factory()->for($customer)->posted()->create([
            'invoice_number' => 'INV-2026-0003',
            'amount_received_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
            'grand_total_paise' => 11800,
        ]);
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'product_name' => 'Assam Tea 500g',
            'quantity' => 2,
            'unit_price_paise' => 10000,
            'tax_percent' => 18,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 3600,
            'line_total_paise' => 23600,
        ]);

        $this->get(route('sales.invoices.edit', $invoice))
            ->assertOk()
            ->assertSee('Edit INV-2026-0003')
            ->assertSee('Add Line Item')
            ->assertSee('Available Qty')
            ->assertSee('Rate')
            ->assertSee('Tax')
            ->assertSee('Amount')
            ->assertSee('Total QTY')
            ->assertSee('Order Summary')
            ->assertSee('Update invoice')
            ->assertSee('Close')
            ->assertSee('Assam Tea 500g')
            ->assertSee('Asha Rao')
            ->assertDontSee('Generate Bill')
            ->assertSee(route('sales.invoices.update', $invoice), false);
    }

    public function test_sales_invoice_pdf_downloads_as_a_pdf_file(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0099',
        ]);
        $product = Product::factory()->create();
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create();

        $response = $this->get(route('sales.invoices.pdf', $invoice));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }
}
