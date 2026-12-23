<?php

namespace Tests\Feature;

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
            ->assertSee('Add Product')
            ->assertSee('Generate Bill')
            ->assertSee('Low Stock Alert')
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

    public function test_preview_returns_422_when_items_are_missing(): void
    {
        $this->postJson('/api/orders/preview', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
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
