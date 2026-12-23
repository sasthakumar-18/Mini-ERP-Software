<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\StockMovement;
use Database\Seeders\ProductSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReviewFixesTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_seeder_sets_opening_stock_through_stock_movements(): void
    {
        $this->seed(ProductSeeder::class);

        $tea = Product::query()->where('code', 'TEA-500G')->firstOrFail();

        $this->assertSame(35, $tea->stock_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $tea->id,
            'type' => StockMovementType::Adjustment->value,
            'quantity_change' => 35,
            'stock_after' => 35,
            'reason' => 'Opening stock',
        ]);
        $this->assertSame(
            0,
            Product::query()->where('code', 'WATER-1L')->firstOrFail()->stock_on_hand,
        );
        $this->assertSame(
            0,
            StockMovement::query()->where('product_id', Product::query()->where('code', 'WATER-1L')->value('id'))->count(),
        );
    }

    public function test_product_list_rejects_an_oversized_search_term(): void
    {
        $this->get(route('products.index', ['q' => str_repeat('a', 151)]))
            ->assertSessionHasErrors('q');
    }

    public function test_customer_order_history_rejects_an_invalid_email(): void
    {
        $this->getJson('/api/customers/not-an-email/orders')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_credit_note_rejects_duplicate_invoice_item_lines(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = SalesInvoice::factory()->posted()->create([
            'status' => DocumentStatus::Posted,
        ]);
        $item = SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 5,
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 50000,
            'line_tax_paise' => 0,
            'line_total_paise' => 50000,
        ]);

        $this->postJson(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Duplicate return lines',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 3],
                ['sales_invoice_item_id' => $item->id, 'quantity' => 3],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.sales_invoice_item_id', 'items.1.sales_invoice_item_id']);
    }
}
