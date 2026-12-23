<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ProductCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_list_searches_by_name_and_paginates(): void
    {
        Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
        ]);
        Product::factory()->count(15)->create();

        $this->get(route('products.index', ['q' => 'Assam']))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertDontSee('No products found.');

        $this->get(route('products.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Products');
    }

    public function test_product_list_shows_stock_and_a_low_stock_badge(): void
    {
        Product::factory()->create([
            'name' => 'Packaged Drinking Water 1L',
            'stock_on_hand' => 0,
            'reorder_level' => null,
            'is_active' => true,
        ]);
        Product::factory()->create([
            'name' => 'Inactive Soap',
            'stock_on_hand' => 0,
            'reorder_level' => null,
            'is_active' => false,
        ]);

        $this->get(route('products.index'))
            ->assertOk()
            ->assertSee('Stock on hand')
            ->assertSee('Packaged Drinking Water 1L')
            ->assertSee('Low Stock')
            ->assertSee('Inactive Soap')
            ->assertSee('S.NO');
    }

    public function test_product_view_shows_created_and_updated_by(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
        ]);

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name)
            ->assertSee('Wed, Dec 23, 2026 10:00 AM');
    }

    public function test_valid_product_is_created_with_opening_stock_movement(): void
    {
        $response = $this->post(route('products.store'), [
            'code' => 'SOAP-125G',
            'name' => 'Bath Soap 125g',
            'unit_price' => '42.00',
            'tax_percent' => '18',
            'opening_stock' => 12,
            'reorder_level' => 5,
            'is_active' => '1',
        ]);

        $product = Product::query()->where('code', 'SOAP-125G')->first();

        $response->assertRedirect(route('products.show', $product));
        $this->assertSame(4200, $product->unit_price_paise);
        $this->assertSame(12, $product->stock_on_hand);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovementType::Adjustment->value,
            'quantity_change' => 12,
            'stock_after' => 12,
            'reason' => 'Opening stock',
        ]);
    }

    public function test_duplicate_product_code_is_rejected_in_the_same_company(): void
    {
        Product::factory()->create(['code' => 'TEA-500G']);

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
    }

    public function test_store_returns_422_when_required_product_fields_are_missing(): void
    {
        $this->postJson(route('products.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code', 'name', 'unit_price', 'tax_percent', 'opening_stock']);

        $this->assertDatabaseCount('products', 0);
    }

    public function test_product_update_changes_details_without_changing_stock(): void
    {
        $product = Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'unit_price_paise' => 21000,
            'stock_on_hand' => 34,
        ]);

        $this->put(route('products.update', $product), [
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g Premium',
            'unit_price' => '220.50',
            'tax_percent' => '5',
            'stock_on_hand' => 0,
            'is_active' => '1',
        ])->assertRedirect(route('products.show', $product));

        $product->refresh();
        $this->assertSame('Assam Tea 500g Premium', $product->name);
        $this->assertSame(22050, $product->unit_price_paise);
        $this->assertSame(34, $product->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_product_can_be_soft_deleted(): void
    {
        $product = Product::factory()->create(['name' => 'Toor Dal 1kg']);

        $this->delete(route('products.destroy', $product))
            ->assertRedirect(route('products.index'));

        $this->assertSoftDeleted($product);
        $this->get(route('products.index'))
            ->assertOk()
            ->assertDontSee('Toor Dal 1kg');
    }

    public function test_product_list_escapes_html_in_the_product_name(): void
    {
        Product::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);

        $response = $this->get(route('products.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
