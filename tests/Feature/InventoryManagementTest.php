<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InventoryManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_inventory_page_lists_current_stock_per_product(): void
    {
        Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 18,
            'reorder_level' => null,
            'is_active' => true,
        ]);

        $this->get(route('inventory.index'))
            ->assertOk()
            ->assertSee('Inventory')
            ->assertSee('TEA-500G')
            ->assertSee('Assam Tea 500g')
            ->assertSee('18')
            ->assertSee('Stock ledger')
            ->assertSee('Adjust stock')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
    }

    public function test_inventory_low_stock_filter_hides_products_above_the_threshold(): void
    {
        config(['inventory.low_stock_threshold' => 10]);

        Product::factory()->create([
            'name' => 'Low Stock Tea',
            'stock_on_hand' => 4,
            'reorder_level' => null,
            'is_active' => true,
        ]);
        Product::factory()->create([
            'name' => 'Healthy Stock Tea',
            'stock_on_hand' => 25,
            'reorder_level' => null,
            'is_active' => true,
        ]);

        $this->get(route('inventory.index', ['low_stock' => 1]))
            ->assertOk()
            ->assertSee('Low Stock Tea')
            ->assertDontSee('Healthy Stock Tea');
    }

    public function test_stock_ledger_filters_by_product_date_range_and_movement_type(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $tea = Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
        ]);
        $water = Product::factory()->create([
            'code' => 'WATER-1L',
            'name' => 'Packaged Drinking Water 1L',
        ]);

        StockMovement::factory()->for($tea)->create([
            'type' => StockMovementType::Purchase,
            'quantity_change' => 10,
            'stock_after' => 10,
            'created_at' => '2026-12-20 09:00:00',
        ]);
        StockMovement::factory()->for($tea)->create([
            'type' => StockMovementType::Sale,
            'quantity_change' => -2,
            'stock_after' => 8,
            'created_at' => '2026-12-23 09:00:00',
        ]);
        StockMovement::factory()->for($water)->create([
            'type' => StockMovementType::Sale,
            'quantity_change' => -1,
            'stock_after' => 4,
            'created_at' => '2026-12-23 09:30:00',
        ]);

        $this->get(route('inventory.ledger', [
            'product_id' => $tea->id,
            'from_date' => '2026-12-22',
            'to_date' => '2026-12-23',
            'type' => StockMovementType::Sale->value,
        ]))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('-2')
            ->assertSee('8')
            ->assertDontSee('Wed, Dec 23, 2026 9:30 AM')
            ->assertDontSee('+10');
    }

    public function test_stock_ledger_links_to_the_source_sales_invoice(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'ledger@example.com',
            'customer_name' => 'Ledger Customer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => 20000,
        ])->assertCreated();

        $invoice = SalesInvoice::query()->firstOrFail();

        $this->get(route('inventory.ledger'))
            ->assertOk()
            ->assertSee($invoice->invoice_number)
            ->assertSee(route('sales.invoices.show', $invoice), false)
            ->assertSee('-2')
            ->assertSee('8')
            ->assertSee('Created by')
            ->assertSee($this->user->name);
    }

    public function test_manual_adjustment_updates_stock_through_the_ledger(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 10,
        ]);

        $this->post(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'quantity_change' => -3,
            'reason' => 'Damaged packets',
        ])->assertRedirect(route('inventory.ledger', ['product_id' => $product->id]));

        $this->assertSame(7, $product->fresh()->stock_on_hand);

        $movement = StockMovement::query()->firstOrFail();
        $this->assertSame(StockMovementType::Adjustment, $movement->type);
        $this->assertSame(-3, $movement->quantity_change);
        $this->assertSame(7, $movement->stock_after);
        $this->assertSame('Damaged packets', $movement->reason);
        $this->assertNull($movement->reference_type);
        $this->assertNull($movement->reference_id);
    }

    public function test_positive_adjustment_increases_stock_through_the_ledger(): void
    {
        $product = Product::factory()->create([
            'stock_on_hand' => 7,
        ]);

        $this->post(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'quantity_change' => 5,
            'reason' => 'Found extra packets',
        ])->assertRedirect(route('inventory.ledger', ['product_id' => $product->id]));

        $this->assertSame(12, $product->fresh()->stock_on_hand);

        $movement = StockMovement::query()->firstOrFail();
        $this->assertSame(StockMovementType::Adjustment, $movement->type);
        $this->assertSame(5, $movement->quantity_change);
        $this->assertSame(12, $movement->stock_after);
        $this->assertSame('Found extra packets', $movement->reason);
    }

    public function test_adjustment_requires_a_reason_and_a_non_zero_quantity(): void
    {
        $product = Product::factory()->create(['stock_on_hand' => 10]);

        $this->postJson(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'quantity_change' => 0,
            'reason' => '',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['quantity_change', 'reason'])
            ->assertJsonPath('errors.quantity_change.0', 'Enter a positive or negative quantity. Zero is not allowed.')
            ->assertJsonPath('errors.reason.0', 'A reason is required for a stock adjustment.');

        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_negative_adjustment_cannot_take_stock_below_zero(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 2,
        ]);

        $this->postJson(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'quantity_change' => -3,
            'reason' => 'Cycle count',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Insufficient stock for Assam Tea 500g. Available quantity: 2.');

        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_inventory_page_escapes_html_in_the_product_name(): void
    {
        Product::factory()->create([
            'name' => '<script>alert("xss")</script>',
            'stock_on_hand' => 12,
        ]);

        $response = $this->get(route('inventory.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_stock_ledger_escapes_html_in_the_adjustment_reason(): void
    {
        $product = Product::factory()->create([
            'stock_on_hand' => 10,
        ]);

        $this->post(route('inventory.adjustments.store'), [
            'product_id' => $product->id,
            'quantity_change' => 1,
            'reason' => '<script>alert("xss")</script>',
        ])->assertRedirect();

        $response = $this->get(route('inventory.ledger'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
