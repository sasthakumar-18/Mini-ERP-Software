<?php

namespace App\Services;

use InvalidArgumentException;

class InvoiceCalculator
{
    /**
     * Merge duplicate product lines, snapshot line amounts in paise, and round
     * the grand total to the nearest rupee.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return array{
     *     lines: list<array<string, mixed>>,
     *     subtotal_paise: int,
     *     tax_paise: int,
     *     round_off_paise: int,
     *     grand_total_paise: int,
     *     total_paise: int
     * }
     */
    public function calculate(array $lines, string $unitPriceField = 'unit_price_paise'): array
    {
        $mergedLines = $this->mergeDuplicateLines($lines, $unitPriceField);
        $calculatedLines = [];
        $subtotalPaise = 0;
        $taxPaise = 0;

        foreach ($mergedLines as $line) {
            $calculatedLine = $this->calculateLine($line, $unitPriceField);
            $calculatedLines[] = $calculatedLine;
            $subtotalPaise += $calculatedLine['line_subtotal_paise'];
            $taxPaise += $calculatedLine['line_tax_paise'];
        }

        $unroundedTotal = $subtotalPaise + $taxPaise;
        $grandTotalPaise = $this->roundToNearestRupee($unroundedTotal);

        return [
            'lines' => $calculatedLines,
            'subtotal_paise' => $subtotalPaise,
            'tax_paise' => $taxPaise,
            'round_off_paise' => $grandTotalPaise - $unroundedTotal,
            'grand_total_paise' => $grandTotalPaise,
            'total_paise' => $grandTotalPaise,
        ];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    public function calculateLine(array $line, string $unitPriceField = 'unit_price_paise'): array
    {
        $quantity = (int) ($line['quantity'] ?? 0);
        $unitPricePaise = (int) ($line[$unitPriceField] ?? 0);

        if ($quantity < 1) {
            throw new InvalidArgumentException('Line quantity must be greater than zero.');
        }

        $lineSubtotalPaise = $quantity * $unitPricePaise;
        $lineTaxPaise = $this->roundTax($lineSubtotalPaise, $line['tax_percent'] ?? 0);
        $lineTotalPaise = $lineSubtotalPaise + $lineTaxPaise;

        return [
            'product_id' => isset($line['product_id']) ? (int) $line['product_id'] : null,
            'product_code' => $line['product_code'] ?? null,
            'product_name' => $line['product_name'] ?? null,
            'quantity' => $quantity,
            $unitPriceField => $unitPricePaise,
            'tax_percent' => $this->normalizeTaxPercent($line['tax_percent'] ?? 0),
            'line_subtotal_paise' => $lineSubtotalPaise,
            'line_tax_paise' => $lineTaxPaise,
            'line_total_paise' => $lineTotalPaise,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private function mergeDuplicateLines(array $lines, string $unitPriceField): array
    {
        $merged = [];

        foreach ($lines as $line) {
            if (! isset($line['product_id'])) {
                throw new InvalidArgumentException('Each line must include a product_id.');
            }

            $productId = (int) $line['product_id'];

            if (! isset($merged[$productId])) {
                $merged[$productId] = $line;
                $merged[$productId]['product_id'] = $productId;
                $merged[$productId]['quantity'] = (int) $line['quantity'];
                $merged[$productId][$unitPriceField] = (int) ($line[$unitPriceField] ?? 0);

                continue;
            }

            $merged[$productId]['quantity'] += (int) $line['quantity'];
        }

        return array_values($merged);
    }

    private function roundTax(int $lineSubtotalPaise, int|float|string $taxPercent): int
    {
        $basisPoints = $this->taxPercentToHundredths($taxPercent);

        return $this->divideRounded($lineSubtotalPaise * $basisPoints, 10_000);
    }

    private function roundToNearestRupee(int $amountPaise): int
    {
        $remainder = $amountPaise % 100;

        if ($remainder >= 50) {
            return $amountPaise + (100 - $remainder);
        }

        return $amountPaise - $remainder;
    }

    private function divideRounded(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }

    private function taxPercentToHundredths(int|float|string $taxPercent): int
    {
        $normalized = $this->normalizeTaxPercent($taxPercent);
        [$whole, $fraction] = array_pad(explode('.', $normalized, 2), 2, '0');
        $fraction = str_pad(substr($fraction, 0, 2), 2, '0');

        return ((int) $whole * 100) + (int) $fraction;
    }

    private function normalizeTaxPercent(int|float|string $taxPercent): string
    {
        if (is_int($taxPercent)) {
            return $taxPercent.'.00';
        }

        $value = trim((string) $taxPercent);

        if ($value === '') {
            return '0.00';
        }

        if (! str_contains($value, '.')) {
            return $value.'.00';
        }

        [$whole, $fraction] = explode('.', $value, 2);

        return $whole.'.'.str_pad(substr($fraction, 0, 2), 2, '0');
    }
}
