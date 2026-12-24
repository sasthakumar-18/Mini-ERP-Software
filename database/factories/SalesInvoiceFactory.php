<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesInvoice>
 */
class SalesInvoiceFactory extends Factory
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
            'invoice_number' => 'INV-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'customer_id' => Customer::factory(),
            'status' => DocumentStatus::Draft,
            'invoice_date' => fake()->date(),
            'subtotal_paise' => $subtotal,
            'tax_paise' => $tax,
            'round_off_paise' => $grandTotal - $unrounded,
            'grand_total_paise' => $grandTotal,
            'amount_received_paise' => 0,
            'balance_returned_paise' => 0,
            'paid_paise' => 0,
            'credited_paise' => 0,
            'due_date' => null,
            'payment_status' => PaymentStatus::Unpaid,
            'idempotency_key' => null,
            'notes' => fake()->optional()->sentence(),
            'posted_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }

    public function posted(): static
    {
        return $this->state(function (array $attributes) {
            return [
                'status' => DocumentStatus::Posted,
                'amount_received_paise' => $attributes['grand_total_paise'],
                'paid_paise' => $attributes['grand_total_paise'],
                'payment_status' => PaymentStatus::Paid,
                'posted_at' => now(),
            ];
        });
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
