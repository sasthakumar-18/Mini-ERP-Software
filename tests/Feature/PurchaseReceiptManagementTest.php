<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Models\Company;
use App\Models\Payment;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PurchaseReceiptManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_receipt_list_searches_filters_and_shows_totals_excluding_cancelled(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create([
            'name' => 'Kaveri Mills',
            'email' => 'kaveri@example.com',
        ]);
        PurchaseReceipt::factory()->for($vendor)->create([
            'receipt_number' => 'PAY-2026-0101',
            'receipt_date' => '2026-12-10',
            'reference' => 'NEFT-KAVERI',
            'amount_paise' => 15000,
            'allocated_paise' => 10000,
            'unallocated_paise' => 5000,
            'status' => ReceiptStatus::Posted,
        ]);
        PurchaseReceipt::factory()->for($vendor)->cancelled()->create([
            'receipt_number' => 'PAY-2026-0102',
            'receipt_date' => '2026-12-11',
            'amount_paise' => 8000,
            'allocated_paise' => 8000,
            'unallocated_paise' => 0,
        ]);
        PurchaseReceipt::factory()->create([
            'receipt_number' => 'PAY-2026-0103',
            'receipt_date' => '2026-11-01',
            'amount_paise' => 4000,
            'allocated_paise' => 4000,
            'unallocated_paise' => 0,
        ]);

        $this->get(route('purchases.receipts.index'))
            ->assertOk()
            ->assertSee('Purchase receipts')
            ->assertSee('PAY-2026-0101')
            ->assertSee('New purchase receipt');

        $this->get(route('purchases.receipts.index', ['q' => 'NEFT-KAVERI']))
            ->assertOk()
            ->assertSee('PAY-2026-0101')
            ->assertDontSee('PAY-2026-0103');

        $this->get(route('purchases.receipts.index', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'status' => ReceiptStatus::Posted->value,
            'vendor_id' => $vendor->id,
        ]))
            ->assertOk()
            ->assertSee('PAY-2026-0101')
            ->assertDontSee('PAY-2026-0102')
            ->assertDontSee('PAY-2026-0103')
            ->assertSee('₹150.00');
    }

    public function test_create_page_renders_vendor_search_and_allocation_controls(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => 'Nilgiri Spices',
        ]);

        $this->get(route('purchases.receipts.create'))
            ->assertOk()
            ->assertSee('New Purchase Receipt')
            ->assertSee('Search vendor')
            ->assertSee('Amount Paid')
            ->assertSee('Vendor outstanding')
            ->assertSee('Paid and Debited')
            ->assertSee('Auto Allocate')
            ->assertSee('Unallocated (advance)')
            ->assertSee('Nilgiri Spices');
    }

    public function test_create_page_preselects_the_vendor_and_invoice_from_the_query_string(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Spices']);
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0701',
            'grand_total_paise' => 22000,
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->get(route('purchases.receipts.create', [
            'vendor_id' => $vendor->id,
            'invoice_id' => $invoice->id,
        ]))
            ->assertOk()
            ->assertSee('Nilgiri Spices')
            ->assertSee('value="'.$vendor->id.'"', false)
            ->assertSee('data-preselect-invoice="'.$invoice->id.'"', false)
            ->assertSee('value="220.00"', false);
    }

    public function test_open_invoices_returns_unpaid_posted_invoices_net_of_debit_notes(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create();
        $newer = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20', '2026-12-22');
        $older = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-10', '2026-12-18', debitedPaise: 3000);
        $this->postedUnpaidPurchase($vendor, 5000, '2026-12-01', '2026-12-05', paidPaise: 5000);
        PurchaseReceipt::factory()->for($vendor)->advance()->create([
            'amount_paise' => 2500,
            'allocated_paise' => 0,
            'unallocated_paise' => 2500,
        ]);

        $this->getJson(route('purchases.receipts.open-invoices', $vendor))
            ->assertOk()
            ->assertJsonPath('outstanding_paise', 15000)
            ->assertJsonPath('advance_paise', 2500)
            ->assertJsonPath('invoices.0.id', $older->id)
            ->assertJsonPath('invoices.0.days_overdue', 5)
            ->assertJsonPath('invoices.0.debited_paise', 3000)
            ->assertJsonPath('invoices.0.settled_paise', 3000)
            ->assertJsonPath('invoices.0.balance_paise', 5000)
            ->assertJsonPath('invoices.1.id', $newer->id)
            ->assertJsonCount(2, 'invoices');
    }

    public function test_open_invoices_excludes_drafts_and_cancelled_invoices(): void
    {
        $vendor = Vendor::factory()->create();
        $posted = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-10');
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PINV-DRAFT-0101',
            'grand_total_paise' => 7000,
            'paid_paise' => 0,
            'debited_paise' => 0,
        ]);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-CAN-0101',
            'status' => DocumentStatus::Cancelled,
            'grand_total_paise' => 9000,
            'paid_paise' => 0,
            'debited_paise' => 0,
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled unpaid bill',
        ]);

        $this->getJson(route('purchases.receipts.open-invoices', $vendor))
            ->assertOk()
            ->assertJsonCount(1, 'invoices')
            ->assertJsonPath('invoices.0.id', $posted->id)
            ->assertJsonMissing(['invoice_number' => 'PINV-DRAFT-0101'])
            ->assertJsonMissing(['invoice_number' => 'PUR-CAN-0101']);
    }

    public function test_store_allocates_to_invoices_and_keeps_the_remainder_as_advance(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20');

        $this->post(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Upi->value,
            'reference' => 'UPI-100',
            'amount_paid' => '150.00',
            'notes' => 'Vendor settlement',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = PurchaseReceipt::query()->firstOrFail();
        $this->assertSame('PAY-2026-0001', $receipt->receipt_number);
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

    public function test_store_rejects_an_allocation_above_the_invoice_balance_after_debit_notes(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20', debitedPaise: 2000);

        $response = $this->postJson(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '150.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '90.00'],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations.0.amount']);
        $this->assertSame(
            "Allocation cannot exceed the outstanding balance of {$invoice->invoice_number}.",
            $response->json('errors')['allocations.0.amount'][0],
        );

        $this->assertSame(0, PurchaseReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
    }

    public function test_store_rejects_allocations_that_exceed_the_amount_paid(): void
    {
        $vendor = Vendor::factory()->create();
        $first = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-10');
        $second = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20');

        $this->postJson(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '150.00',
            'allocations' => [
                ['invoice_id' => $first->id, 'amount' => '100.00'],
                ['invoice_id' => $second->id, 'amount' => '100.00'],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['allocations'])
            ->assertJsonPath(
                'errors.allocations.0',
                'Allocated amount cannot exceed the amount paid.',
            );

        $this->assertSame(0, PurchaseReceipt::query()->count());
    }

    public function test_store_requires_a_vendor_and_a_positive_amount(): void
    {
        $this->postJson(route('purchases.receipts.store'), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['vendor_id', 'receipt_date', 'method', 'amount_paid']);

        $this->assertSame(0, PurchaseReceipt::query()->count());
    }

    public function test_cancel_reverses_allocations_and_restores_invoice_balances(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20');

        $this->post(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '100.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = PurchaseReceipt::query()->firstOrFail();

        $this->post(route('purchases.receipts.cancel', $receipt), [
            'cancel_reason' => 'Entered twice',
        ])->assertRedirect(route('purchases.receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(ReceiptStatus::Cancelled, $receipt->status);
        $this->assertSame('Entered twice', $receipt->cancel_reason);
        $this->assertNotNull(Payment::query()->first()->reversed_at);
        $this->assertSame(0, $invoice->fresh()->paid_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->fresh()->payment_status);
    }

    public function test_cancel_requires_a_reason(): void
    {
        $receipt = PurchaseReceipt::factory()->create();

        $this->postJson(route('purchases.receipts.cancel', $receipt), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason'])
            ->assertJsonPath('errors.cancel_reason.0', 'Enter a reason for cancelling this receipt.');

        $this->assertSame(ReceiptStatus::Posted, $receipt->fresh()->status);
    }

    public function test_already_cancelled_receipt_cannot_be_cancelled_again(): void
    {
        $receipt = PurchaseReceipt::factory()->cancelled()->create([
            'cancel_reason' => 'Original reason',
        ]);

        $this->postJson(route('purchases.receipts.cancel', $receipt), [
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

        $vendor = Vendor::factory()->create(['name' => 'Kaveri Mills']);
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20');
        $invoice->update(['invoice_number' => 'PUR-2026-0601']);

        $this->post(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '150.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = PurchaseReceipt::query()->firstOrFail();

        $this->get(route('purchases.receipts.show', $receipt))
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Kaveri Mills')
            ->assertSee('PUR-2026-0601')
            ->assertSee('₹100.00')
            ->assertSee('2026-12-23')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name)
            ->assertSee('Allocate Advance')
            ->assertSee('Cancel receipt');
    }

    public function test_print_and_pdf_render_the_receipt_with_company_details(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $this->company->update([
            'name' => 'Nilgiri Traders',
            'address' => '12 Market Road, Coimbatore',
            'gstin' => '33AAAAA0000A1Z5',
        ]);

        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-20');
        $invoice->update(['invoice_number' => 'PUR-2026-0701']);

        $this->post(route('purchases.receipts.store'), [
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '100.00',
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '100.00'],
            ],
        ])->assertRedirect();

        $receipt = PurchaseReceipt::query()->firstOrFail();

        $this->get(route('purchases.receipts.print', $receipt))
            ->assertOk()
            ->assertSee($receipt->receipt_number)
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Purchase receipt')
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('33AAAAA0000A1Z5')
            ->assertSee('PUR-2026-0701')
            ->assertSee('2026-12-23');

        $response = $this->get(route('purchases.receipts.pdf', $receipt));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_allocate_advance_applies_unallocated_amount_to_unpaid_invoices(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Spices']);
        $invoice = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-20');
        $receipt = PurchaseReceipt::factory()->for($vendor)->advance()->create([
            'receipt_number' => 'PAY-2026-0801',
            'amount_paise' => 5000,
            'allocated_paise' => 0,
            'unallocated_paise' => 5000,
            'method' => PaymentMethod::Upi,
            'receipt_date' => '2026-12-23',
        ]);

        $this->get(route('purchases.receipts.allocate', $receipt))
            ->assertOk()
            ->assertSee('Allocate Advance')
            ->assertSee('PAY-2026-0801')
            ->assertSee('Nilgiri Spices')
            ->assertSee('Unpaid invoices')
            ->assertSee('Paid and Debited');

        $this->post(route('purchases.receipts.allocate.store', $receipt), [
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount' => '50.00'],
            ],
        ])->assertRedirect(route('purchases.receipts.show', $receipt));

        $receipt->refresh();
        $this->assertSame(5000, $receipt->allocated_paise);
        $this->assertSame(0, $receipt->unallocated_paise);
        $this->assertSame(5000, $invoice->fresh()->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->fresh()->payment_status);
        $this->assertSame(1, Payment::query()->where('receipt_id', $receipt->id)->count());
    }

    public function test_receipt_list_escapes_html_in_the_vendor_name(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        PurchaseReceipt::factory()->for($vendor)->create([
            'receipt_number' => 'PAY-2026-0501',
        ]);

        $response = $this->get(route('purchases.receipts.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_cashier_cannot_open_or_create_purchase_receipts(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $receipt = PurchaseReceipt::factory()->advance()->create();

        $this->get(route('purchases.receipts.index'))->assertForbidden();
        $this->get(route('purchases.receipts.create'))->assertForbidden();
        $this->get(route('purchases.receipts.allocate', $receipt))->assertForbidden();
        $this->post(route('purchases.receipts.store'), [
            'vendor_id' => Vendor::factory()->create()->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash->value,
            'amount_paid' => '10.00',
        ])->assertForbidden();
        $this->post(route('purchases.receipts.allocate.store', $receipt), [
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
        $foreignReceipt = PurchaseReceipt::withoutCompanyScope(function () use ($otherCompany, $otherUser): PurchaseReceipt {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return PurchaseReceipt::factory()->create([
                'receipt_number' => 'PAY-OTHER-0001',
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->get(route('purchases.receipts.show', $foreignReceipt))->assertNotFound();
        $this->get(route('purchases.receipts.allocate', $foreignReceipt))->assertNotFound();
        $this->post(route('purchases.receipts.allocate.store', $foreignReceipt), [
            'allocations' => [
                ['invoice_id' => 1, 'amount' => '10.00'],
            ],
        ])->assertNotFound();
        $this->get(route('purchases.receipts.index'))
            ->assertOk()
            ->assertDontSee('PAY-OTHER-0001');
    }

    public function test_open_invoices_for_another_companys_vendor_returns_not_found(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        $foreignVendor = Vendor::withoutCompanyScope(function () use ($otherCompany, $otherUser): Vendor {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);
            $vendor = Vendor::factory()->create();
            PurchaseInvoice::factory()->posted()->for($vendor)->create([
                'grand_total_paise' => 10000,
                'paid_paise' => 0,
                'debited_paise' => 0,
            ]);

            return $vendor;
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->getJson(route('purchases.receipts.open-invoices', $foreignVendor))->assertNotFound();
    }

    public function test_guest_is_redirected_from_the_receipt_list(): void
    {
        $this->signOut();

        $this->get(route('purchases.receipts.index'))->assertRedirect(route('login'));
    }

    private function postedUnpaidPurchase(
        Vendor $vendor,
        int $grandTotalPaise,
        string $invoiceDate,
        ?string $dueDate = null,
        int $paidPaise = 0,
        int $debitedPaise = 0,
    ): PurchaseInvoice {
        $settledPaise = $paidPaise + $debitedPaise;

        return PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'status' => DocumentStatus::Posted,
            'invoice_date' => $invoiceDate,
            'due_date' => $dueDate,
            'subtotal_paise' => $grandTotalPaise,
            'tax_paise' => 0,
            'round_off_paise' => 0,
            'grand_total_paise' => $grandTotalPaise,
            'paid_paise' => $paidPaise,
            'debited_paise' => $debitedPaise,
            'payment_status' => $settledPaise === 0
                ? PaymentStatus::Unpaid
                : ($settledPaise >= $grandTotalPaise ? PaymentStatus::Paid : PaymentStatus::Partial),
            'posted_at' => now(),
        ]);
    }
}
