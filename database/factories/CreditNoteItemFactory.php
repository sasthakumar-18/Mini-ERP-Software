<?php

namespace Database\Factories;

use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\SalesInvoiceItem;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditNoteItem>
 */
class CreditNoteItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 3);
        $unitPrice = fake()->numberBetween(1_000, 50_000);
        $taxPercent = fake()->randomElement([0, 5, 12, 18]);
        $lineSubtotal = $quantity * $unitPrice;
        $lineTax = (int) round($lineSubtotal * $taxPercent / 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'credit_note_id' => CreditNote::factory(),
            'sales_invoice_item_id' => SalesInvoiceItem::factory(),
            'product_id' => fn (array $attributes) => SalesInvoiceItem::query()->find($attributes['sales_invoice_item_id'])?->product_id,
            'quantity' => $quantity,
            'unit_price_paise' => $unitPrice,
            'tax_percent' => $taxPercent,
            'line_subtotal_paise' => $lineSubtotal,
            'line_tax_paise' => $lineTax,
            'line_total_paise' => $lineSubtotal + $lineTax,
        ];
    }
}
