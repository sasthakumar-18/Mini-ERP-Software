<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantityChange = fake()->numberBetween(1, 20);

        return [
            'product_id' => Product::factory(),
            'type' => StockMovementType::Purchase,
            'quantity_change' => $quantityChange,
            'stock_after' => $quantityChange,
            'reference_type' => null,
            'reference_id' => null,
            'reason' => fake()->optional()->sentence(3),
            'created_by' => null,
            'created_at' => now(),
        ];
    }
}
