<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\PurchaseInvoice;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoice>
 */
class PurchaseInvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(10_000, 200_000);
        $tax = (int) round($subtotal * 0.18);
        $unrounded = $subtotal + $tax;
        $grandTotal = (int) (round($unrounded / 100) * 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'invoice_number' => 'PINV-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'vendor_id' => Vendor::factory(),
            'vendor_bill_number' => fake()->unique()->bothify('VB-#####'),
            'status' => DocumentStatus::Draft,
            'invoice_date' => fake()->date(),
            'subtotal_paise' => $subtotal,
            'tax_paise' => $tax,
            'round_off_paise' => $grandTotal - $unrounded,
            'grand_total_paise' => $grandTotal,
            'paid_paise' => 0,
            'debited_paise' => 0,
            'due_date' => null,
            'payment_status' => PaymentStatus::Unpaid,
            'notes' => fake()->optional()->sentence(),
            'posted_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (): array => [
            'invoice_number' => 'PUR-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'status' => DocumentStatus::Posted,
            'posted_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->posted()->state(fn (): array => [
            'status' => DocumentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled in factory',
        ]);
    }
}
