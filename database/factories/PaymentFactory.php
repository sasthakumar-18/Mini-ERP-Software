<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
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
            'payable_type' => SalesInvoice::class,
            'payable_id' => SalesInvoice::factory(),
            'receipt_type' => null,
            'receipt_id' => null,
            'amount_paise' => fake()->numberBetween(1_000, 200_000),
            'method' => fake()->randomElement(PaymentMethod::cases()),
            'reference' => fake()->optional()->bothify('REF-######'),
            'paid_at' => now(),
            'reversed_at' => null,
        ];
    }
}
