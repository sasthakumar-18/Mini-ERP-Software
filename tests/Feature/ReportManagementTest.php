<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReportManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_reports_index_lists_the_available_reports(): void
    {
        $this->get(route('reports.index'))
            ->assertOk()
            ->assertSee('Sales by date range')
            ->assertSee('Purchases by date range')
            ->assertSee('Stock valuation')
            ->assertSee('Customer outstanding')
            ->assertSee('Vendor outstanding')
            ->assertSee('Ageing');
    }

    public function test_sales_report_filters_posted_invoices_by_date_range_and_shows_totals(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-4001',
            'invoice_date' => '2026-12-10',
            'subtotal_paise' => 10000,
            'tax_paise' => 1800,
            'grand_total_paise' => 11800,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-4002',
            'invoice_date' => '2026-12-20',
            'subtotal_paise' => 20000,
            'tax_paise' => 3600,
            'grand_total_paise' => 23600,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-4003',
            'invoice_date' => '2026-11-30',
            'grand_total_paise' => 50000,
        ]);
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-4004',
            'invoice_date' => '2026-12-15',
            'grand_total_paise' => 99000,
        ]);

        $this->get(route('reports.sales', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]))
            ->assertOk()
            ->assertSee('INV-2026-4001')
            ->assertSee('INV-2026-4002')
            ->assertDontSee('INV-2026-4003')
            ->assertDontSee('INV-2026-4004')
            ->assertSee('Totals (2 invoices)')
            ->assertSee('₹354.00')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
    }

    public function test_sales_report_csv_export_includes_filtered_rows_and_totals(): void
    {
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-4101',
            'invoice_date' => '2026-12-10',
            'subtotal_paise' => 10000,
            'tax_paise' => 1800,
            'grand_total_paise' => 11800,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-4102',
            'invoice_date' => '2026-11-10',
            'grand_total_paise' => 50000,
        ]);

        $response = $this->get(route('reports.sales.export', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertDownload('sales-report.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('INV-2026-4101', $csv);
        $this->assertStringNotContainsString('INV-2026-4102', $csv);
        $this->assertStringContainsString('118.00', $csv);
        $this->assertStringContainsString('Totals', $csv);
    }

    public function test_purchase_report_filters_by_date_range_and_shows_totals(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Traders']);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-4001',
            'invoice_date' => '2026-12-08',
            'subtotal_paise' => 15000,
            'tax_paise' => 2700,
            'grand_total_paise' => 17700,
        ]);
        PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-4002',
            'invoice_date' => '2026-11-08',
            'grand_total_paise' => 40000,
        ]);

        $this->get(route('reports.purchases', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]))
            ->assertOk()
            ->assertSee('PUR-2026-4001')
            ->assertSee('Nilgiri Traders')
            ->assertDontSee('PUR-2026-4002')
            ->assertSee('Totals (1 invoices)')
            ->assertSee('₹177.00');
    }

    public function test_purchase_report_csv_export_includes_totals(): void
    {
        PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-4101',
            'invoice_date' => '2026-12-08',
            'grand_total_paise' => 17700,
        ]);

        $response = $this->get(route('reports.purchases.export', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]));

        $response->assertOk();
        $response->assertDownload('purchase-report.csv');
        $this->assertStringContainsString('PUR-2026-4101', $response->streamedContent());
        $this->assertStringContainsString('Totals', $response->streamedContent());
    }

    public function test_stock_valuation_multiplies_stock_on_hand_by_unit_price_and_totals_the_value(): void
    {
        Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 4,
            'unit_price_paise' => 25000,
        ]);
        Product::factory()->create([
            'code' => 'RICE-25KG',
            'name' => 'Sona Masoori Rice 25kg',
            'stock_on_hand' => 2,
            'unit_price_paise' => 100000,
        ]);

        $this->get(route('reports.stock-valuation'))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('₹1,000.00')
            ->assertSee('₹2,000.00')
            ->assertSee('Totals (2 products)')
            ->assertSee('₹3,000.00');
    }

    public function test_stock_valuation_csv_export_includes_valuation_and_totals(): void
    {
        Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'stock_on_hand' => 4,
            'unit_price_paise' => 25000,
        ]);

        $response = $this->get(route('reports.stock-valuation.export'));

        $response->assertOk();
        $response->assertDownload('stock-valuation-report.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('TEA-500G', $csv);
        $this->assertStringContainsString('1000.00', $csv);
        $this->assertStringContainsString('Totals', $csv);
    }

    public function test_customer_outstanding_subtracts_payments_and_posted_credit_notes(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-4201',
            'grand_total_paise' => 20000,
            'amount_received_paise' => 5000,
            'paid_paise' => 5000,
            'credited_paise' => 3000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        Payment::factory()->create([
            'payable_type' => SalesInvoice::class,
            'payable_id' => $invoice->id,
            'amount_paise' => 5000,
        ]);
        CreditNote::factory()->posted()->create([
            'sales_invoice_id' => $invoice->id,
            'customer_id' => $customer->id,
            'total_paise' => 3000,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-4202',
            'grand_total_paise' => 15000,
            'amount_received_paise' => 15000,
            'paid_paise' => 15000,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->get(route('reports.customer-outstanding'))
            ->assertOk()
            ->assertSee('Asha Rao')
            ->assertSee('₹120.00')
            ->assertSee('Totals (1 customers)')
            ->assertDontSee('INV-2026-4202');
    }

    public function test_customer_outstanding_csv_export_includes_totals(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'grand_total_paise' => 20000,
            'amount_received_paise' => 0,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $response = $this->get(route('reports.customer-outstanding.export'));

        $response->assertOk();
        $response->assertDownload('customer-outstanding-report.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Asha Rao', $csv);
        $this->assertStringContainsString('200.00', $csv);
        $this->assertStringContainsString('Totals', $csv);
    }

    public function test_vendor_outstanding_subtracts_payments_and_posted_debit_notes(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => 'Nilgiri Traders',
            'email' => 'nilgiri@example.com',
        ]);
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-4201',
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        Payment::factory()->create([
            'payable_type' => PurchaseInvoice::class,
            'payable_id' => $invoice->id,
            'amount_paise' => 10000,
        ]);
        DebitNote::factory()->posted()->create([
            'purchase_invoice_id' => $invoice->id,
            'vendor_id' => $vendor->id,
            'total_paise' => 5000,
        ]);

        $this->get(route('reports.vendor-outstanding'))
            ->assertOk()
            ->assertSee('Nilgiri Traders')
            ->assertSee('₹150.00')
            ->assertSee('Totals (1 vendors)');
    }

    public function test_vendor_outstanding_csv_export_includes_totals(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Traders']);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'grand_total_paise' => 30000,
        ]);

        $response = $this->get(route('reports.vendor-outstanding.export'));

        $response->assertOk();
        $response->assertDownload('vendor-outstanding-report.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Nilgiri Traders', $csv);
        $this->assertStringContainsString('300.00', $csv);
        $this->assertStringContainsString('Totals', $csv);
    }

    public function test_sales_report_rejects_an_inverted_date_range(): void
    {
        $this->from(route('reports.sales'))
            ->get(route('reports.sales', [
                'from_date' => '2026-12-31',
                'to_date' => '2026-12-01',
            ]))
            ->assertRedirect(route('reports.sales'))
            ->assertSessionHasErrors('to_date');
    }

    public function test_reports_escape_html_in_customer_and_product_names(): void
    {
        $customer = Customer::factory()->create([
            'name' => "O'Reilly <script>alert('xss')</script>",
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-4301',
            'invoice_date' => '2026-12-10',
        ]);
        Product::factory()->create([
            'name' => '<img src=x onerror=alert(1)>',
            'code' => 'XSS-1',
            'stock_on_hand' => 1,
            'unit_price_paise' => 1000,
        ]);

        $sales = $this->get(route('reports.sales', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
        ]))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $sales);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $sales);

        $stock = $this->get(route('reports.stock-valuation'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $stock);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $stock);
    }
}
