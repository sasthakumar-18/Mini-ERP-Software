<?php

namespace Database\Factories;

use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vendor>
 */
class VendorFactory extends Factory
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
            'name' => fake()->company(),
            'email' => fake()->unique()->companyEmail(),
            'phone' => fake()->numerify('9#########'),
            'gstin' => strtoupper(fake()->bothify('##?????####?#?#')),
            'address' => fake()->address(),
        ];
    }
}
