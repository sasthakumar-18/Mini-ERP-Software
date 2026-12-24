<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgeingReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_ageing_report_groups_receivable_balances_into_day_buckets(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-6101',
            'invoice_date' => '2026-12-10',
            'due_date' => '2026-12-10',
            'grand_total_paise' => 10000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-6102',
            'invoice_date' => '2026-11-10',
            'due_date' => '2026-11-10',
            'grand_total_paise' => 20000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-6103',
            'invoice_date' => '2026-10-10',
            'due_date' => '2026-10-10',
            'grand_total_paise' => 30000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-6104',
            'invoice_date' => '2026-08-01',
            'due_date' => '2026-08-01',
            'grand_total_paise' => 40000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-6199',
            'grand_total_paise' => 50000,
            'paid_paise' => 50000,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->get(route('reports.ageing'))
            ->assertOk()
            ->assertSee('Asha Rao')
            ->assertSee('0 to 30')
            ->assertSee('31 to 60')
            ->assertSee('61 to 90')
            ->assertSee('Over 90')
            ->assertSee('₹100.00')
            ->assertSee('₹200.00')
            ->assertSee('₹300.00')
            ->assertSee('₹400.00')
            ->assertSee('₹1,000.00')
            ->assertDontSee('INV-2026-6199');
    }

    public function test_ageing_report_can_show_payable_balances(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Traders']);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_date' => '2026-12-01',
            'due_date' => '2026-12-01',
            'grand_total_paise' => 25000,
            'paid_paise' => 5000,
            'debited_paise' => 0,
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->get(route('reports.ageing', ['side' => 'payable']))
            ->assertOk()
            ->assertSee('Nilgiri Traders')
            ->assertSee('₹200.00');
    }

    public function test_ageing_csv_export_includes_bucket_totals(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'due_date' => '2026-12-10',
            'grand_total_paise' => 10000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $response = $this->get(route('reports.ageing.export'));

        $response->assertOk();
        $response->assertDownload('ageing-report.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('Asha Rao', $csv);
        $this->assertStringContainsString('100.00', $csv);
        $this->assertStringContainsString('0 to 30', $csv);
    }

    public function test_cashier_cannot_open_the_ageing_report(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $this->get(route('reports.ageing'))->assertForbidden();
    }
}
