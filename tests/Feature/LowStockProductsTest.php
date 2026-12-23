<?php

namespace Tests\Feature;

use App\Models\Product;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LowStockProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_products_at_or_below_the_configured_threshold(): void
    {
        config(['inventory.low_stock_threshold' => 10]);

        $low = Product::factory()->create([
            'name' => 'Low Stock Tea',
            'stock_on_hand' => 10,
            'reorder_level' => null,
        ]);
        Product::factory()->create([
            'name' => 'Healthy Stock Tea',
            'stock_on_hand' => 11,
            'reorder_level' => null,
        ]);
        $reorder = Product::factory()->create([
            'name' => 'Reorder Oil',
            'stock_on_hand' => 18,
            'reorder_level' => 20,
        ]);
        Product::factory()->inactive()->create([
            'name' => 'Inactive Low Stock',
            'stock_on_hand' => 1,
            'reorder_level' => null,
        ]);

        $response = $this->getJson('/api/products/low-stock');

        $response->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $low->id)
            ->assertJsonPath('data.1.id', $reorder->id);
    }

    public function test_threshold_query_parameter_overrides_the_configured_default(): void
    {
        config(['inventory.low_stock_threshold' => 10]);

        Product::factory()->create([
            'stock_on_hand' => 8,
            'reorder_level' => null,
        ]);
        $veryLow = Product::factory()->create([
            'stock_on_hand' => 4,
            'reorder_level' => null,
        ]);

        $this->getJson('/api/products/low-stock?threshold=5')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $veryLow->id);
    }

    public function test_returns_422_when_threshold_is_invalid(): void
    {
        $this->getJson('/api/products/low-stock?threshold=-1')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['threshold']);
    }
}
