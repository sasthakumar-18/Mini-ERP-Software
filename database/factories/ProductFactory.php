<?php

namespace Database\Factories;

use App\Models\Product;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'code' => strtoupper(fake()->unique()->bothify('SKU-####')),
            'name' => fake()->unique()->words(3, true),
            'unit_price_paise' => fake()->numberBetween(1_000, 250_000),
            'tax_percent' => fake()->randomElement([0, 5, 12, 18]),
            'stock_on_hand' => fake()->numberBetween(15, 120),
            'reorder_level' => fake()->optional()->numberBetween(5, 25),
            'is_active' => true,
        ];
    }

    public function lowStock(): static
    {
        return $this->state(fn (array $attributes) => [
            'stock_on_hand' => fake()->numberBetween(0, (int) config('inventory.low_stock_threshold')),
            'reorder_level' => null,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
