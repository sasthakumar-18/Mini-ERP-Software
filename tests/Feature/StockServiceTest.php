<?php

namespace Tests\Feature;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_sale_decreases_stock_and_writes_movement(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 10,
        ]);
        $invoice = SalesInvoice::factory()->create();

        $movements = DB::transaction(fn () => app(StockService::class)->sale(
            [['product_id' => $product->id, 'quantity' => 3]],
            $invoice,
        ));

        $this->assertSame(7, $product->fresh()->stock_on_hand);
        $this->assertCount(1, $movements);
        $this->assertSame(StockMovementType::Sale, $movements->first()->type);
        $this->assertSame(-3, $movements->first()->quantity_change);
        $this->assertSame(7, $movements->first()->stock_after);
        $this->assertSame($invoice->getMorphClass(), $movements->first()->reference_type);
        $this->assertSame($invoice->id, $movements->first()->reference_id);
    }

    public function test_sale_rejects_quantity_above_stock_on_hand(): void
    {
        $product = Product::factory()->create([
            'name' => 'Toned Milk 1L',
            'stock_on_hand' => 2,
        ]);

        try {
            DB::transaction(fn () => app(StockService::class)->sale(
                [['product_id' => $product->id, 'quantity' => 3]],
            ));
            $this->fail('Expected InsufficientStockException was not thrown.');
        } catch (InsufficientStockException $exception) {
            $this->assertSame('Toned Milk 1L', $exception->productName);
            $this->assertSame(2, $exception->availableQuantity);
        }

        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_purchase_increases_stock(): void
    {
        $product = Product::factory()->create(['stock_on_hand' => 4]);

        DB::transaction(fn () => app(StockService::class)->purchase(
            [['product_id' => $product->id, 'quantity' => 6]],
        ));

        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Purchase, StockMovement::query()->first()->type);
        $this->assertSame(6, StockMovement::query()->first()->quantity_change);
    }

    public function test_reversal_writes_opposite_movements(): void
    {
        $product = Product::factory()->create(['stock_on_hand' => 10]);
        $invoice = SalesInvoice::factory()->create();

        DB::transaction(function () use ($product, $invoice): void {
            app(StockService::class)->sale(
                [['product_id' => $product->id, 'quantity' => 4]],
                $invoice,
            );
        });

        DB::transaction(fn () => app(StockService::class)->reversal($invoice, 'Cancelled sale'));

        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(2, StockMovement::query()->count());
        $this->assertSame(StockMovementType::Reversal, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(4, StockMovement::query()->latest('id')->first()->quantity_change);
    }
}
