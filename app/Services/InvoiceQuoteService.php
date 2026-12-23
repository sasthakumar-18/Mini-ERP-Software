<?php

namespace App\Services;

use App\Models\Product;
use App\Support\CompanyAccess;

class InvoiceQuoteService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private ChangeDenominationService $denominations,
        private CompanyAccess $access,
    ) {}

    /**
     * @param  list<array{product_id: int, quantity: int, unit_price_paise?: int|null}>  $items
     * @return array<string, mixed>
     */
    public function quote(array $items, ?int $amountReceivedPaise): array
    {
        $products = Product::query()
            ->whereIn('id', collect($items)->pluck('product_id')->unique()->all())
            ->get()
            ->keyBy('id');

        $lines = [];

        foreach ($items as $item) {
            $product = $products->get($item['product_id']);

            if ($product === null) {
                continue;
            }

            $lines[] = [
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => (int) $item['quantity'],
                'unit_price_paise' => $this->unitPricePaise($product, $item),
                'tax_percent' => $product->tax_percent,
                'stock_on_hand' => $product->stock_on_hand,
            ];
        }

        $totals = $this->calculator->calculate($lines);
        $balanceReturnedPaise = $amountReceivedPaise === null
            ? null
            : $amountReceivedPaise - $totals['grand_total_paise'];

        return [
            'lines' => $totals['lines'],
            'subtotal_paise' => $totals['subtotal_paise'],
            'tax_paise' => $totals['tax_paise'],
            'round_off_paise' => $totals['round_off_paise'],
            'grand_total_paise' => $totals['grand_total_paise'],
            'amount_received_paise' => $amountReceivedPaise,
            'balance_returned_paise' => $balanceReturnedPaise,
            'change_denominations' => $balanceReturnedPaise !== null && $balanceReturnedPaise > 0
                ? $this->denominations->breakdown($balanceReturnedPaise)
                : ['notes' => [], 'remaining_paise' => 0],
        ];
    }

    /**
     * @param  array{unit_price_paise?: int|null}  $item
     */
    public function unitPricePaise(Product $product, array $item): int
    {
        if (
            $this->access->canManageOperations()
            && array_key_exists('unit_price_paise', $item)
            && $item['unit_price_paise'] !== null
        ) {
            return (int) $item['unit_price_paise'];
        }

        return (int) $product->unit_price_paise;
    }
}
