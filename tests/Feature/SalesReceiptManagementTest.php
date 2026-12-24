<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_list_searches_filters_and_shows_totals_excluding_cancelled(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        SalesReceipt::factory()->for($customer)->create([
            'receipt_number' => 'RCT-2026-0101',
            'receipt_date' => '2026-12-10',
            'reference' => 'UPI-ASHA',
            'amount_paise' => 15000,
            'allocated_paise' => 10000,
            'unallocated_paise' => 5000,
            'status' => ReceiptStatus::Posted,
        ]);
        SalesReceipt::factory()->for($customer)->cancelled()->create([
            'receipt_number' => 'RCT-2026-0102',
            'receipt_date' => '2026-12-11',
            'amount_paise' => 8000,
            'allocated_paise' => 8000,
            'unallocated_paise' => 0,
        ]);
        SalesReceipt::factory()->create([
            'receipt_number' => 'RCT-2026-0103',
            'receipt_date' => '2026-11-01',
            'amount_paise' => 4000,
            'allocated_paise' => 4000,
            'unallocated_paise' => 0,
        ]);

        $this->get(route('sales.receipts.index'))
            ->assertOk()
            ->assertSee('Sales receipts')
            ->assertSee('RCT-2026-0101')
            ->assertSee('New sales receipt');

        $this->get(route('sales.receipts.index', ['q' => 'UPI-ASHA']))
            ->assertOk()
            ->assertSee('RCT-2026-0101')
            ->assertDontSee('RCT-2026-0103');

        $this->get(route('sales.receipts.index', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'status' => ReceiptStatus::Posted->value,
            'customer_id' => $customer->id,
        ]))
            ->assertOk()
            ->assertSee('RCT-2026-0101')
            ->assertDontSee('RCT-2026-0102')
            ->assertDontSee('RCT-2026-0103')
            ->assertSee('₹150.00');
    }

    public function test_create_page_renders_customer_search_and_allocation_controls(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Meera Shah',
        ]);

        $this->get(route('sales.receipts.create'))
            ->assertOk()
            ->assertSee('New Sales Receipt')
            ->assertSee('Search customer')
            ->assertSee('Amount Received')
            ->assertSee('Available advance')
            ->assertSee('Auto Allocate')
            ->assertSee('Unallocated (advance)')
            ->assertSee('Meera Shah');
    }

    public function test_create_page_preselects_the_customer_and_invoice_from_the_query_string(): void
    {
        $customer = Customer::factory()->create(['name' => 'Meera Shah']);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0701',
            'grand_total_paise' => 18000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->get(route('sales.receipts.create', [
            'customer_id' => $customer->id,
            'invoice_id' => $invoice->id,
        ]))
            ->assertOk()
            ->assertSee('Meera Shah')
            ->assertSee('value="'.$customer->id.'"', false)
            ->assertSee('data-preselect-invoice="'.$invoice->id.'"', false)
            ->assertSee('value="180.00"', false);
    }

    public function test_open_invoices_returns_unpaid_posted_invoices_oldest_first_with_overdue_days(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create();
        $newer = $this->postedUnpaidSale($customer, 10000, '2026-12-20', '2026-12-22');
        $older = $this->postedUnpaidSale($customer, 8000, '2026-12-10', '2026-12-18');
        $this->postedUnpaidSale($customer, 5000, '2026-12-01', '2026-12-05', paidPaise: 5000);
        SalesReceipt::factory()->for($customer)->advance()->create([
            'amount_paise' => 2500,
            'allocated_paise' => 0,
            'unallocated_paise' => 2500,
        ]);

        $this->getJson(route('sales.receipts.open-invoices', $customer))
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 18000)
            ->assertJsonPath('advance_paise', 2500)
            ->assertJsonPath('invoices.0.id', $older->id)
            ->assertJsonPath('invoices.0.days_overdue', 5)
            ->assertJsonPath('invoices.0.balance_paise', 8000)
            ->assertJsonPath('invoices.1.id', $newer->id)
            ->assertJsonCount(2, 'invoices');
    }

    public function test_open_invoices_excludes_drafts_and_cancelled_invoices(): void
    {
        $customer = Customer::factory()->create();
        $posted = $this->postedUnpaidSale($customer, 8000, '2026-12-10');
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-DRAFT-0101',
            'grand_total_paise' => 7000,
            'paid_paise' => 0,
            'credited_paise' => 0,
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-CAN-0101',
            'status' => DocumentStatus::Cancelled,
            'grand_total_paise' => 9000,
            'paid_paise' => 0,
            'credited_paise' => 0,
            'posted_at' => now(),
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled unpaid bill',
        ]);

        $this->getJson(route('sales.receipts.open-invoices', $customer))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.id', $posted->id)
            ->assertJsonMissing(['invoice_number' => 'INV-DRAFT-0101'])
            ->assertJsonMissing(['invoice_number' => 'INV-CAN-0101']);
    }

    public function test_store_allocates_to_invoices_and_keeps_the_remainder_as_advance(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $this->post(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Upi->value,
            'reference' => 'UPI-100',
            'amount_received' => '150.00',
            'notes' => 'Counter collection',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = SalesReceipt::query()->firstOrFail();
        $this->assertSame('RCT-2026-0001', $receipt->receipt_number);
        $this->assertSame(ReceiptStatus::Posted, $receipt->status);
        $this->assertSame(15000, $receipt->amount_paise);
        $this->assertSame(10000, $receipt->allocated_paise);
        $this->assertSame(5000, $receipt->unallocated_paise);
        $this->assertSame($this->user->id, $receipt->created_by);
        $this->assertSame(10000, $invoice->fresh()->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->fresh()->payment_status);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame($receipt->id, Payment::query()->first()->receipt_id);
    }

    public function test_store_rejects_an_allocation_above_the_invoice_balance(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $response = $this->postJson(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '150.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '120.00'],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations.0.amount']);
        $this->assertSame(
            "Allocation cannot exceed the outstanding balance of {$invoice->invoice_number}.",
            $response->json('errors')['allocations.0.amount'][0],
        );

        $this->assertSame(0, SalesReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
    }

    public function test_store_rejects_allocations_that_exceed_the_amount_received(): void
    {
        $customer = Customer::factory()->create();
        $first = $this->postedUnpaidSale($customer, 10000, '2026-12-10');
        $second = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $this->postJson(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '150.00',
            'allocations' => [
                ['invoice_id' => $first->id, 'amount' => '100.00'],
                ['invoice_id' => $second->id, 'amount' => '100.00'],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations'])
            ->assertJsonPath(
                'errors.allocations.0',
                'Allocated amount cannot exceed the amount received.',
            );

        $this->assertSame(0, SalesReceipt::query()->count());
    }

    public function test_store_requires_a_customer_and_a_positive_amount(): void
    {
        $this->postJson(route('sales.receipts.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_id', 'receipt_date', 'method', 'amount_received']);

        $this->assertSame(0, SalesReceipt::query()->count());
    }

    public function test_cancel_reverses_allocations_and_restores_invoice_balances(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $this->post(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '100.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = SalesReceipt::query()->firstOrFail();

        $this->post(route('sales.receipts.cancel', $receipt), [
            'cancel_reason' => 'Entered twice',
        ])->assertRedirect(route('sales.receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Cancelled, $receipt->status);
        $this->assertSame('Entered twice', $receipt->cancel_reason);
        $this->assertNotNull(Payment::query()->first()->reversed_at);
        $this->assertSame(0, $invoice->fresh()->paid_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->fresh()->payment_status);
    }

    public function test_cancel_requires_a_reason(): void
    {
        $receipt = SalesReceipt::factory()->create();

        $this->postJson(route('sales.receipts.cancel', $receipt), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason'])
            ->assertJsonPath('errors.cancel_reason.0', 'Enter a reason for cancelling this receipt.');

        $this->assertSame(ReceiptStatus::Posted, $receipt->fresh()->status);
    }

    public function test_already_cancelled_receipt_cannot_be_cancelled_again(): void
    {
        $receipt = SalesReceipt::factory()->cancelled()->create([
            'cancel_reason' => 'Original reason',
        ]);

        $this->postJson(route('sales.receipts.cancel', $receipt), [
            'cancel_reason' => 'Second attempt',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason'])
            ->assertJsonPath('errors.cancel_reason.0', 'This receipt is already cancelled.');

        $this->assertSame('Original reason', $receipt->fresh()->cancel_reason);
        $this->assertSame(ReceiptStatus::Cancelled, $receipt->fresh()->status);
    }

    public function test_show_page_renders_allocations_audit_fields_and_allocate_advance(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        $invoice->update(['invoice_number' => 'INV-2026-0601']);

        $this->post(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '150.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = SalesReceipt::query()->firstOrFail();

        $this->get(route('sales.receipts.show', $receipt))
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Asha Rao')
            ->assertSee('INV-2026-0601')
            ->assertSee('₹100.00')
            ->assertSee('2026-12-23')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name)
            ->assertSee('Allocate Advance')
            ->assertSee('Cancel receipt');
    }

    public function test_cancelled_receipt_view_hides_cancel_and_allocate_advance(): void
    {
        $receipt = SalesReceipt::factory()->cancelled()->advance()->create([
            'unallocated_paise' => 5000,
            'allocated_paise' => 0,
            'amount_paise' => 5000,
        ]);

        $this->get(route('sales.receipts.show', $receipt))
            ->assertOk()
            ->assertDontSee('Cancel receipt')
            ->assertDontSee('Allocate Advance')
            ->assertSee('Cancelled');
    }

    public function test_print_and_pdf_render_the_receipt_with_company_details(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $this->company->update([
            'name' => 'Nilgiri Traders',
            'address' => '12 Market Road, Coimbatore',
            'gstin' => '33AAAAA0000A1Z5',
        ]);

        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        $invoice->update(['invoice_number' => 'INV-2026-0701']);

        $this->post(route('sales.receipts.store'), [
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '100.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = SalesReceipt::query()->firstOrFail();

        $this->get(route('sales.receipts.print', $receipt))
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('33AAAAA0000A1Z5')
            ->assertSee('INV-2026-0701')
            ->assertSee('2026-12-23');

        $response = $this->get(route('sales.receipts.pdf', $receipt));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_allocate_advance_page_opens_the_receipt_customer(): void
    {
        $customer = Customer::factory()->create(['name' => 'Meera Shah']);
        $receipt = SalesReceipt::factory()->for($customer)->advance()->create([
            'receipt_number' => 'RCT-2026-0801',
            'amount_paise' => 5000,
            'allocated_paise' => 0,
            'unallocated_paise' => 5000,
        ]);

        $this->get(route('sales.receipts.allocate', $receipt))
            ->assertOk()
            ->assertSee('Allocate Advance')
            ->assertSee('RCT-2026-0801')
            ->assertSee('Meera Shah')
            ->assertSee('Unpaid invoices')
            ->assertSee('Allocate advance');
    }

    public function test_allocate_advance_applies_unallocated_amount_to_unpaid_invoices(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 8000, '2026-12-20');
        $receipt = SalesReceipt::factory()->for($customer)->advance()->create([
            'amount_paise' => 5000,
            'allocated_paise' => 0,
            'unallocated_paise' => 5000,
            'method' => PaymentMethod::Upi,
            'receipt_date' => '2026-12-23',
        ]);

        $this->post(route('sales.receipts.allocate.store', $receipt), [
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '50.00'],
            ],
        ])->assertRedirect(route('sales.receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(5000, $receipt->allocated_paise);
        $this->assertSame(0, $receipt->unallocated_paise);
        $this->assertSame(5000, $invoice->fresh()->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->fresh()->payment_status);
        $this->assertSame(1, Payment::query()->where('receipt_id', $receipt->id)->count());
    }

    public function test_allocate_advance_rejects_an_amount_above_the_unallocated_advance(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        $receipt = SalesReceipt::factory()->for($customer)->advance()->create([
            'amount_paise' => 4000,
            'allocated_paise' => 0,
            'unallocated_paise' => 4000,
        ]);

        $this->postJson(route('sales.receipts.allocate.store', $receipt), [
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '50.00'],
            ],
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations'])
            ->assertJsonPath('errors.allocations.0', 'Allocated amount cannot exceed the unallocated advance.');

        $this->assertSame(0, $receipt->fresh()->allocated_paise);
        $this->assertSame(4000, $receipt->fresh()->unallocated_paise);
        $this->assertSame(0, $invoice->fresh()->paid_paise);
    }

    public function test_allocate_advance_is_unavailable_when_nothing_is_unallocated(): void
    {
        $receipt = SalesReceipt::factory()->create([
            'amount_paise' => 4000,
            'allocated_paise' => 4000,
            'unallocated_paise' => 0,
        ]);

        $this->get(route('sales.receipts.allocate', $receipt))
            ->assertRedirect(route('sales.receipts.show', $receipt))
            ->assertSessionHas('error', 'This receipt has no unallocated advance.');
    }

    public function test_cancelled_receipt_cannot_open_allocate_advance(): void
    {
        $receipt = SalesReceipt::factory()->cancelled()->advance()->create([
            'amount_paise' => 4000,
            'allocated_paise' => 0,
            'unallocated_paise' => 4000,
        ]);

        $this->get(route('sales.receipts.allocate', $receipt))
            ->assertRedirect(route('sales.receipts.show', $receipt))
            ->assertSessionHas('error', 'Only posted receipts can receive advance allocations.');
    }

    public function test_receipt_list_escapes_html_in_the_customer_name(): void
    {
        $customer = Customer::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        SalesReceipt::factory()->for($customer)->create([
            'receipt_number' => 'RCT-2026-0501',
        ]);

        $response = $this->get(route('sales.receipts.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_cashier_cannot_open_or_create_sales_receipts(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $receipt = SalesReceipt::factory()->advance()->create();

        $this->get(route('sales.receipts.index'))->assertForbidden();
        $this->get(route('sales.receipts.create'))->assertForbidden();
        $this->get(route('sales.receipts.allocate', $receipt))->assertForbidden();
        $this->post(route('sales.receipts.store'), [
            'customer_id' => Customer::factory()->create()->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_received' => '10.00',
        ])->assertForbidden();
        $this->post(route('sales.receipts.allocate.store', $receipt), [
            'allocations' => [
                ['invoice_id' => 1, 'amount' => '10.00'],
            ],
        ])->assertForbidden();
    }

    public function test_receipt_from_another_company_returns_not_found(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        $foreignReceipt = SalesReceipt::withoutCompanyScope(function () use ($otherCompany, $otherUser): SalesReceipt {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return SalesReceipt::factory()->create([
                'receipt_number' => 'RCT-OTHER-0001',
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->get(route('sales.receipts.show', $foreignReceipt))->assertNotFound();
        $this->get(route('sales.receipts.allocate', $foreignReceipt))->assertNotFound();
        $this->post(route('sales.receipts.allocate.store', $foreignReceipt), [
            'allocations' => [
                ['invoice_id' => 1, 'amount' => '10.00'],
            ],
        ])->assertNotFound();
        $this->get(route('sales.receipts.index'))
            ->assertOk()
            ->assertDontSee('RCT-OTHER-0001');
    }

    public function test_open_invoices_for_another_companys_customer_returns_not_found(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        $foreignCustomer = Customer::withoutCompanyScope(function () use ($otherCompany, $otherUser): Customer {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);
            $customer = Customer::factory()->create();
            SalesInvoice::factory()->for($customer)->create([
                'status' => DocumentStatus::Posted,
                'grand_total_paise' => 10000,
                'paid_paise' => 0,
                'credited_paise' => 0,
                'posted_at' => now(),
            ]);

            return $customer;
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->getJson(route('sales.receipts.open-invoices', $foreignCustomer))->assertNotFound();
    }

    public function test_guest_is_redirected_from_the_receipt_list(): void
    {
        $this->signOut();

        $this->get(route('sales.receipts.index'))->assertRedirect(route('login'));
    }

    private function postedUnpaidSale(
        Customer $customer,
        int $grandTotalPaise,
        string $invoiceDate,
        ?string $dueDate = null,
        int $paidPaise = 0,
    ): SalesInvoice {
        return SalesInvoice::factory()->for($customer)->create([
            'status' => DocumentStatus::Posted,
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'subtotal_paise' => $grandTotalPaise,
            'tax_paise' => 0,
            'round_off_paise' => 0,
            'grand_total_paise' => $grandTotalPaise,
            'amount_received_paise' => $paidPaise,
            'paid_paise' => $paidPaise,
            'credited_paise' => 0,
            'payment_status' => $paidPaise === 0
                ? PaymentStatus::Unpaid
                : ($paidPaise >= $grandTotalPaise ? PaymentStatus::Paid : PaymentStatus::Partial),
            'posted_at' => now(),
        ]);
    }
}
