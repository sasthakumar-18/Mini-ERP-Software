<?php

namespace Tests\Unit;

use App\Services\InvoiceCalculator;
use PHPUnit\Framework\TestCase;

class InvoiceCalculatorTest extends TestCase
{
    public function test_line_tax_is_rounded_and_grand_total_rounds_to_nearest_rupee(): void
    {
        $result = (new InvoiceCalculator)->calculate([
            [
                'product_id' => 1,
                'product_code' => 'TEA-500G',
                'product_name' => 'Assam Tea 500g',
                'quantity' => 1,
                'unit_price_paise' => 1999,
                'tax_percent' => '18.00',
            ],
        ]);

        $this->assertSame(1999, $result['lines'][0]['line_subtotal_paise']);
        $this->assertSame(360, $result['lines'][0]['line_tax_paise']);
        $this->assertSame(2359, $result['lines'][0]['line_total_paise']);
        $this->assertSame(1999, $result['subtotal_paise']);
        $this->assertSame(360, $result['tax_paise']);
        $this->assertSame(2400, $result['grand_total_paise']);
        $this->assertSame(41, $result['round_off_paise']);
        $this->assertSame('TEA-500G', $result['lines'][0]['product_code']);
    }

    public function test_duplicate_product_lines_are_merged_before_totals(): void
    {
        $result = (new InvoiceCalculator)->calculate([
            [
                'product_id' => 7,
                'product_code' => 'SALT-1KG',
                'product_name' => 'Iodised Salt 1kg',
                'quantity' => 1,
                'unit_price_paise' => 2800,
                'tax_percent' => 5,
            ],
            [
                'product_id' => 7,
                'product_code' => 'SALT-1KG',
                'product_name' => 'Iodised Salt 1kg',
                'quantity' => 2,
                'unit_price_paise' => 2800,
                'tax_percent' => 5,
            ],
        ]);

        $this->assertCount(1, $result['lines']);
        $this->assertSame(3, $result['lines'][0]['quantity']);
        $this->assertSame(8400, $result['subtotal_paise']);
        $this->assertSame(420, $result['tax_paise']);
        $this->assertSame(8800, $result['grand_total_paise']);
        $this->assertSame(-20, $result['round_off_paise']);
    }

    public function test_purchase_lines_use_unit_cost_paise(): void
    {
        $result = (new InvoiceCalculator)->calculate([
            [
                'product_id' => 3,
                'product_code' => 'OIL-1L',
                'product_name' => 'Sunflower Oil 1L',
                'quantity' => 2,
                'unit_cost_paise' => 10000,
                'tax_percent' => '5.00',
            ],
        ], 'unit_cost_paise');

        $this->assertSame(20000, $result['lines'][0]['line_subtotal_paise']);
        $this->assertSame(1000, $result['tax_paise']);
        $this->assertSame(21000, $result['total_paise']);
        $this->assertSame(10000, $result['lines'][0]['unit_cost_paise']);
    }
}
