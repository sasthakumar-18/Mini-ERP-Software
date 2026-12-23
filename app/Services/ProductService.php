<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;

class ProductService
{
    public function __construct(private StockService $stock) {}

    /**
     * @param  array{code: string, name: string, unit_price_paise: int, tax_percent: string, reorder_level: int|null, is_active: bool}  $attributes
     */
    public function create(array $attributes, int $openingStock): Product
    {
        return DB::transaction(function () use ($attributes, $openingStock): Product {
            $product = Product::query()->create([
                ...$attributes,
                'stock_on_hand' => 0,
            ]);

            if ($openingStock > 0) {
                $this->stock->adjustment($product->id, $openingStock, 'Opening stock');
            }

            return $product->refresh();
        });
    }
}
