<?php

namespace Database\Factories;

use App\Enums\DocumentStatus;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DebitNote>
 */
class DebitNoteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(1_000, 50_000);
        $tax = (int) round($subtotal * 0.18);
        $unrounded = $subtotal + $tax;
        $total = (int) (round($unrounded / 100) * 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'note_number' => 'DN-'.now()->year.'-'.fake()->unique()->numerify('####'),
            'purchase_invoice_id' => PurchaseInvoice::factory(),
            'vendor_id' => fn (array $attributes) => PurchaseInvoice::query()->find($attributes['purchase_invoice_id'])?->vendor_id,
            'status' => DocumentStatus::Draft,
            'note_date' => fake()->date(),
            'reason' => fake()->sentence(4),
            'subtotal_paise' => $subtotal,
            'tax_paise' => $tax,
            'round_off_paise' => $total - $unrounded,
            'total_paise' => $total,
            'posted_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }

    public function posted(): static
    {
        return $this->state(fn (): array => [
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
