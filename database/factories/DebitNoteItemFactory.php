<?php

namespace Database\Factories;

use App\Models\DebitNote;
use App\Models\DebitNoteItem;
use App\Models\PurchaseInvoiceItem;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DebitNoteItem>
 */
class DebitNoteItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 3);
        $unitCost = fake()->numberBetween(1_000, 50_000);
        $taxPercent = fake()->randomElement([0, 5, 12, 18]);
        $lineSubtotal = $quantity * $unitCost;
        $lineTax = (int) round($lineSubtotal * $taxPercent / 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'debit_note_id' => DebitNote::factory(),
            'purchase_invoice_item_id' => PurchaseInvoiceItem::factory(),
            'product_id' => fn (array $attributes) => PurchaseInvoiceItem::query()->find($attributes['purchase_invoice_item_id'])?->product_id,
            'quantity' => $quantity,
            'unit_cost_paise' => $unitCost,
            'tax_percent' => $taxPercent,
            'line_subtotal_paise' => $lineSubtotal,
            'line_tax_paise' => $lineTax,
            'line_total_paise' => $lineSubtotal + $lineTax,
        ];
    }
}
