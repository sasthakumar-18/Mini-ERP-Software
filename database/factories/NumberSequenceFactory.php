<?php

namespace Database\Factories;

use App\Enums\NumberSequenceType;
use App\Models\NumberSequence;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NumberSequence>
 */
class NumberSequenceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => fake()->randomElement(NumberSequenceType::cases()),
            'year' => (int) now()->year,
            'last_number' => 0,
        ];
    }
}
