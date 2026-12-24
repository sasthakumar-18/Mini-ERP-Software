<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Enums\ReceiptStatus;
use App\Models\PurchaseReceipt;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseReceipt>
 */
class PurchaseReceiptFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $amountPaise = fake()->numberBetween(1_000, 200_000);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'receipt_number' => 'PAY-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'vendor_id' => Vendor::factory(),
            'receipt_date' => fake()->date(),
            'method' => fake()->randomElement(PaymentMethod::cases()),
            'reference' => fake()->optional()->bothify('REF-######'),
            'amount_paise' => $amountPaise,
            'allocated_paise' => $amountPaise,
            'unallocated_paise' => 0,
            'status' => ReceiptStatus::Posted,
            'notes' => fake()->optional()->sentence(),
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }

    public function advance(): static
    {
        return $this->state(function (array $attributes): array {
            $amountPaise = (int) $attributes['amount_paise'];

            return [
                'allocated_paise' => 0,
                'unallocated_paise' => $amountPaise,
            ];
        });
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => [
            'status' => ReceiptStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled in factory',
        ]);
    }
}
