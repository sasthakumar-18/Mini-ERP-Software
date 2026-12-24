<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PartyStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_view_shows_outstanding_advance_and_running_statement(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-5101',
            'invoice_date' => '2026-12-01',
            'grand_total_paise' => 20000,
            'paid_paise' => 5000,
            'credited_paise' => 3000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        CreditNote::factory()->posted()->create([
            'note_number' => 'CN-2026-5101',
            'sales_invoice_id' => SalesInvoice::query()->where('invoice_number', 'INV-2026-5101')->value('id'),
            'customer_id' => $customer->id,
            'note_date' => '2026-12-05',
            'total_paise' => 3000,
        ]);
        SalesReceipt::factory()->for($customer)->create([
            'receipt_number' => 'RCT-2026-5101',
            'receipt_date' => '2026-12-10',
            'amount_paise' => 8000,
            'allocated_paise' => 5000,
            'unallocated_paise' => 3000,
            'status' => ReceiptStatus::Posted,
        ]);
        SalesReceipt::factory()->for($customer)->cancelled()->create([
            'receipt_number' => 'RCT-2026-5199',
            'amount_paise' => 9000,
            'unallocated_paise' => 9000,
        ]);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Outstanding')
            ->assertSee('₹120.00')
            ->assertSee('Advance')
            ->assertSee('₹30.00')
            ->assertSee('Statement')
            ->assertSeeInOrder(['INV-2026-5101', 'CN-2026-5101', 'RCT-2026-5101'])
            ->assertSee('₹170.00')
            ->assertSee('₹90.00')
            ->assertDontSee('RCT-2026-5199')
            ->assertSee('Export CSV');
    }

    public function test_customer_statement_includes_counter_sale_payments_in_the_running_balance(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-5301',
            'invoice_date' => '2026-12-01',
            'grand_total_paise' => 9900,
            'paid_paise' => 9900,
            'payment_status' => PaymentStatus::Paid,
        ]);
        Payment::factory()->create([
            'payable_type' => SalesInvoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => null,
            'receipt_id' => null,
            'amount_paise' => 9900,
            'paid_at' => '2026-12-01 10:00:00',
        ]);
        Payment::factory()->create([
            'payable_type' => SalesInvoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => null,
            'receipt_id' => null,
            'amount_paise' => 9900,
            'paid_at' => '2026-12-02 10:00:00',
            'reversed_at' => '2026-12-02 11:00:00',
        ]);

        $this->get(route('customers.show', $customer))
            ->assertOk()
            ->assertSee('Outstanding')
            ->assertSee('₹0.00')
            ->assertSee('Counter sale')
            ->assertSee('₹99.00');

        $csv = $this->get(route('customers.statement', $customer))->streamedContent();

        $this->assertSame(1, substr_count($csv, 'Counter sale'));
        $this->assertStringContainsString('99.00,0.00', $csv);
    }

    public function test_customer_statement_csv_export_includes_running_balance(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-5201',
            'invoice_date' => '2026-12-01',
            'grand_total_paise' => 20000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $response = $this->get(route('customers.statement', $customer));

        $response->assertOk();
        $response->assertDownload('customer-'.$customer->id.'-statement.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('INV-2026-5201', $csv);
        $this->assertStringContainsString('200.00', $csv);
        $this->assertStringContainsString('Balance', $csv);
    }

    public function test_vendor_view_shows_outstanding_advance_and_running_statement(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Traders']);
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-5101',
            'invoice_date' => '2026-12-01',
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        DebitNote::factory()->posted()->create([
            'note_number' => 'DN-2026-5101',
            'purchase_invoice_id' => $invoice->id,
            'vendor_id' => $vendor->id,
            'note_date' => '2026-12-05',
            'total_paise' => 5000,
        ]);
        PurchaseReceipt::factory()->for($vendor)->create([
            'receipt_number' => 'PAY-2026-5101',
            'receipt_date' => '2026-12-10',
            'amount_paise' => 12000,
            'allocated_paise' => 10000,
            'unallocated_paise' => 2000,
            'status' => ReceiptStatus::Posted,
        ]);

        $this->get(route('vendors.show', $vendor))
            ->assertOk()
            ->assertSee('Outstanding')
            ->assertSee('₹150.00')
            ->assertSee('Advance')
            ->assertSee('₹20.00')
            ->assertSeeInOrder(['PUR-2026-5101', 'DN-2026-5101', 'PAY-2026-5101'])
            ->assertSee('Export CSV');
    }

    public function test_vendor_statement_csv_export_includes_running_balance(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Traders']);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-5201',
            'invoice_date' => '2026-12-01',
            'grand_total_paise' => 30000,
        ]);

        $response = $this->get(route('vendors.statement', $vendor));

        $response->assertOk();
        $response->assertDownload('vendor-'.$vendor->id.'-statement.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('PUR-2026-5201', $csv);
        $this->assertStringContainsString('300.00', $csv);
    }

    public function test_customer_outstanding_endpoint_returns_stored_invoice_balances(): void
    {
        $customer = Customer::factory()->create(['email' => 'asha@example.com']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'grand_total_paise' => 20000,
            'paid_paise' => 5000,
            'credited_paise' => 3000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'grand_total_paise' => 15000,
            'paid_paise' => 15000,
            'payment_status' => PaymentStatus::Paid,
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'status' => DocumentStatus::Draft,
            'grand_total_paise' => 99000,
            'paid_paise' => 0,
        ]);

        $this->getJson('/api/customers/'.urlencode($customer->email).'/outstanding')
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 12000)
            ->assertJsonPath('advance_paise', 0);
    }

    public function test_customer_outstanding_treats_a_paid_then_credited_invoice_as_settled(): void
    {
        $customer = Customer::factory()->create(['email' => 'asha@example.com']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'grand_total_paise' => 20000,
            'paid_paise' => 20000,
            'credited_paise' => 5000,
            'payment_status' => PaymentStatus::Paid,
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'grand_total_paise' => 15000,
            'paid_paise' => 3000,
            'credited_paise' => 0,
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->getJson('/api/customers/'.urlencode($customer->email).'/outstanding')
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 12000)
            ->assertJsonPath('advance_paise', 0);
    }

    public function test_vendor_outstanding_endpoint_returns_stored_invoice_balances(): void
    {
        $vendor = Vendor::factory()->create();
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->getJson(route('purchases.invoices.vendor-outstanding', $vendor))
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 15000)
            ->assertJsonPath('advance_paise', 0);
    }

    public function test_vendor_outstanding_treats_a_paid_then_debited_invoice_as_settled(): void
    {
        $vendor = Vendor::factory()->create();
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'grand_total_paise' => 18000,
            'paid_paise' => 18000,
            'debited_paise' => 4000,
            'payment_status' => PaymentStatus::Paid,
        ]);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->getJson(route('purchases.invoices.vendor-outstanding', $vendor))
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 15000)
            ->assertJsonPath('advance_paise', 0);
    }

    public function test_cashier_cannot_export_a_vendor_statement(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);
        $vendor = Vendor::factory()->create();

        $this->get(route('vendors.statement', $vendor))->assertForbidden();
    }

    public function test_statement_export_returns_404_for_another_companys_customer(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        app(CurrentCompany::class)->set($otherCompany, $otherUser);
        $customer = Customer::factory()->create();
        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->get(route('customers.statement', $customer))->assertNotFound();
    }
}
