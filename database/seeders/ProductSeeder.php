<?php

namespace Database\Seeders;

use App\Models\Product;
use App\Services\StockService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $products = [
            ['code' => 'RICE-25KG', 'name' => 'Sona Masoori Rice 25kg', 'unit_price_paise' => 145000, 'tax_percent' => 5, 'stock_on_hand' => 42, 'reorder_level' => null],
            ['code' => 'WHEAT-10KG', 'name' => 'Whole Wheat Atta 10kg', 'unit_price_paise' => 52000, 'tax_percent' => 5, 'stock_on_hand' => 4, 'reorder_level' => null],
            ['code' => 'SUGAR-5KG', 'name' => 'Refined Sugar 5kg', 'unit_price_paise' => 24500, 'tax_percent' => 5, 'stock_on_hand' => 8, 'reorder_level' => null],
            ['code' => 'SALT-1KG', 'name' => 'Iodised Salt 1kg', 'unit_price_paise' => 2800, 'tax_percent' => 5, 'stock_on_hand' => 90, 'reorder_level' => 15],
            ['code' => 'OIL-1L', 'name' => 'Sunflower Oil 1L', 'unit_price_paise' => 16500, 'tax_percent' => 5, 'stock_on_hand' => 18, 'reorder_level' => 20],
            ['code' => 'DAL-1KG', 'name' => 'Toor Dal 1kg', 'unit_price_paise' => 14200, 'tax_percent' => 5, 'stock_on_hand' => 6, 'reorder_level' => 12],
            ['code' => 'TEA-500G', 'name' => 'Assam Tea 500g', 'unit_price_paise' => 21000, 'tax_percent' => 5, 'stock_on_hand' => 35, 'reorder_level' => null],
            ['code' => 'COFFEE-200G', 'name' => 'Filter Coffee 200g', 'unit_price_paise' => 18500, 'tax_percent' => 5, 'stock_on_hand' => 22, 'reorder_level' => 10],
            ['code' => 'MILK-1L', 'name' => 'Toned Milk 1L', 'unit_price_paise' => 6200, 'tax_percent' => 0, 'stock_on_hand' => 3, 'reorder_level' => null],
            ['code' => 'BISC-200G', 'name' => 'Glucose Biscuits 200g', 'unit_price_paise' => 3500, 'tax_percent' => 18, 'stock_on_hand' => 55, 'reorder_level' => null],
            ['code' => 'SOAP-125G', 'name' => 'Bath Soap 125g', 'unit_price_paise' => 4200, 'tax_percent' => 18, 'stock_on_hand' => 70, 'reorder_level' => 20],
            ['code' => 'SHAMP-180', 'name' => 'Herbal Shampoo 180ml', 'unit_price_paise' => 16500, 'tax_percent' => 18, 'stock_on_hand' => 9, 'reorder_level' => null],
            ['code' => 'PASTE-150', 'name' => 'Toothpaste 150g', 'unit_price_paise' => 8900, 'tax_percent' => 18, 'stock_on_hand' => 28, 'reorder_level' => null],
            ['code' => 'DETG-1KG', 'name' => 'Detergent Powder 1kg', 'unit_price_paise' => 12500, 'tax_percent' => 18, 'stock_on_hand' => 14, 'reorder_level' => 16],
            ['code' => 'DISH-500', 'name' => 'Dishwash Liquid 500ml', 'unit_price_paise' => 9900, 'tax_percent' => 18, 'stock_on_hand' => 31, 'reorder_level' => null],
            ['code' => 'NOTE-A4', 'name' => 'A4 Notebook 172 Pages', 'unit_price_paise' => 7500, 'tax_percent' => 12, 'stock_on_hand' => 48, 'reorder_level' => null],
            ['code' => 'PEN-BLU', 'name' => 'Blue Ball Pen Pack of 10', 'unit_price_paise' => 8000, 'tax_percent' => 12, 'stock_on_hand' => 2, 'reorder_level' => 8],
            ['code' => 'BATT-AA', 'name' => 'AA Batteries Pack of 4', 'unit_price_paise' => 12000, 'tax_percent' => 18, 'stock_on_hand' => 16, 'reorder_level' => null],
            ['code' => 'BULB-9W', 'name' => 'LED Bulb 9W', 'unit_price_paise' => 14500, 'tax_percent' => 18, 'stock_on_hand' => 11, 'reorder_level' => 12],
            ['code' => 'WATER-1L', 'name' => 'Packaged Drinking Water 1L', 'unit_price_paise' => 2000, 'tax_percent' => 18, 'stock_on_hand' => 0, 'reorder_level' => null],
        ];

        $stock = app(StockService::class);

        foreach ($products as $product) {
            $openingStock = (int) $product['stock_on_hand'];

            DB::transaction(function () use ($product, $openingStock, $stock): void {
                $created = Product::query()->create([
                    ...$product,
                    'stock_on_hand' => 0,
                    'is_active' => true,
                ]);

                if ($openingStock > 0) {
                    $stock->adjustment($created->id, $openingStock, 'Opening stock');
                }
            });
        }
    }
}
