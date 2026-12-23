<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseInvoiceItem>
 */
class PurchaseInvoiceItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 5);
        $unitCost = fake()->numberBetween(1_000, 50_000);
        $taxPercent = fake()->randomElement([0, 5, 12, 18]);
        $lineSubtotal = $quantity * $unitCost;
        $lineTax = (int) round($lineSubtotal * $taxPercent / 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'purchase_invoice_id' => PurchaseInvoice::factory(),
            'product_id' => Product::factory(),
            'product_code' => strtoupper(fake()->bothify('SKU-####')),
            'product_name' => fake()->words(3, true),
            'quantity' => $quantity,
            'unit_cost_paise' => $unitCost,
            'tax_percent' => $taxPercent,
            'line_subtotal_paise' => $lineSubtotal,
            'line_tax_paise' => $lineTax,
            'line_total_paise' => $lineSubtotal + $lineTax,
        ];
    }
}
