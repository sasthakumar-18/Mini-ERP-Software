<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Services\CurrentCompany;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SalesInvoiceItem>
 */
class SalesInvoiceItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 5);
        $unitPrice = fake()->numberBetween(1_000, 50_000);
        $taxPercent = fake()->randomElement([0, 5, 12, 18]);
        $lineSubtotal = $quantity * $unitPrice;
        $lineTax = (int) round($lineSubtotal * $taxPercent / 100);

        return [
            'company_id' => fn (): ?int => app(CurrentCompany::class)->id(),
            'sales_invoice_id' => SalesInvoice::factory(),
            'product_id' => Product::factory(),
            'product_code' => strtoupper(fake()->bothify('SKU-####')),
            'product_name' => fake()->words(3, true),
            'quantity' => $quantity,
            'unit_price_paise' => $unitPrice,
            'tax_percent' => $taxPercent,
            'line_subtotal_paise' => $lineSubtotal,
            'line_tax_paise' => $lineTax,
            'line_total_paise' => $lineSubtotal + $lineTax,
        ];
    }

    public function configure(): static
    {
        return $this->afterMaking(function (SalesInvoiceItem $item): void {
            $product = $item->product_id
                ? Product::query()->find($item->product_id)
                : null;

            if ($product !== null) {
                $item->product_code = $product->code;
                $item->product_name = $product->name;
                $item->unit_price_paise = $product->unit_price_paise;
                $item->tax_percent = $product->tax_percent;
            }
        });
    }
}
