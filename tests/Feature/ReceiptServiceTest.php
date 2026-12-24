<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptStatus;
use App\Exceptions\InvalidInvoiceStateException;
use App\Exceptions\InvalidReceiptException;
use App\Models\Company;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\DebitNote;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseReceipt;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesReceipt;
use App\Models\User;
use App\Models\Vendor;
use App\Services\CreditNoteService;
use App\Services\CurrentCompany;
use App\Services\DebitNoteService;
use App\Services\PurchaseInvoiceService;
use App\Services\ReceiptService;
use App\Services\SalesInvoiceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ReceiptServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_unpaid_invoices_returns_posted_open_balances_oldest_first_with_days_overdue(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create();
        $newer = $this->postedUnpaidSale($customer, 10000, '2026-12-20', '2026-12-22');
        $older = $this->postedUnpaidSale($customer, 8000, '2026-12-10', '2026-12-18');
        $this->postedUnpaidSale($customer, 5000, '2026-12-01', '2026-12-05', paidPaise: 5000);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_date' => '2026-12-02',
            'grand_total_paise' => 4000,
        ]);

        $invoices = app(ReceiptService::class)->unpaidInvoices($customer);

        $this->assertSame([$older->id, $newer->id], $invoices->pluck('id')->all());
        $this->assertSame('2026-12-18', $invoices[0]->due_date?->toDateString());
        $this->assertSame(5, $invoices[0]->days_overdue);
        $this->assertSame(1, $invoices[1]->days_overdue);
        $this->assertSame(8000, $invoices[0]->balance_paise);
    }

    public function test_suggest_allocation_fills_oldest_invoices_first(): void
    {
        $customer = Customer::factory()->create();
        $older = $this->postedUnpaidSale($customer, 6000, '2026-12-01');
        $newer = $this->postedUnpaidSale($customer, 6000, '2026-12-10');

        $suggestions = app(ReceiptService::class)->suggestAllocation($customer, 9000);

        $this->assertSame($older->id, $suggestions[0]['invoice_id']);
        $this->assertSame(6000, $suggestions[0]['amount_paise']);
        $this->assertSame($newer->id, $suggestions[1]['invoice_id']);
        $this->assertSame(3000, $suggestions[1]['amount_paise']);
    }

    public function test_create_allocates_to_invoices_and_keeps_the_remainder_as_advance(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $receipt = app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Upi,
            'reference' => 'UPI-100',
            'amount_paise' => 7000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);

        $invoice->refresh();

        $this->assertSame('RCT-2026-0001', $receipt->receipt_number);
        $this->assertSame(ReceiptStatus::Posted, $receipt->status);
        $this->assertSame(4000, $receipt->allocated_paise);
        $this->assertSame(3000, $receipt->unallocated_paise);
        $this->assertSame(4000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(6000, $invoice->balance_paise);
        $this->assertSame(1, Payment::query()->count());
        $this->assertSame($receipt->id, Payment::query()->first()->receipt_id);
        $this->assertNull(Payment::query()->first()->reversed_at);
    }

    public function test_create_rejects_an_allocation_above_the_invoice_balance(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 5000, '2026-12-20');

        $this->expectException(InvalidReceiptException::class);
        $this->expectExceptionMessage('cannot exceed the outstanding balance');

        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 6000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 6000],
            ],
        ]);
    }

    public function test_create_rejects_allocations_that_exceed_the_receipt_amount(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $this->expectException(InvalidReceiptException::class);
        $this->expectExceptionMessage('Allocated amount cannot exceed the receipt amount.');

        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 3000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);
    }

    public function test_cancel_reverses_allocations_and_recalculates_the_invoice(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        $receipt = app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Bank,
            'amount_paise' => 10000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
            ],
        ]);

        $cancelled = app(ReceiptService::class)->cancel($receipt, 'Entered against the wrong customer');

        $invoice->refresh();
        $payment = Payment::query()->firstOrFail();

        $this->assertSame(ReceiptStatus::Cancelled, $cancelled->status);
        $this->assertSame('Entered against the wrong customer', $cancelled->cancel_reason);
        $this->assertNotNull($payment->reversed_at);
        $this->assertSame(0, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(10000, $invoice->balance_paise);
    }

    public function test_allocate_advance_applies_unallocated_money_later(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 8000, '2026-12-20');
        $receipt = app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 8000,
        ]);

        $updated = app(ReceiptService::class)->allocateAdvance($receipt, [
            ['invoice_id' => $invoice->id, 'amount_paise' => 5000],
        ]);

        $invoice->refresh();

        $this->assertSame(5000, $updated->allocated_paise);
        $this->assertSame(3000, $updated->unallocated_paise);
        $this->assertSame(5000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
    }

    public function test_purchase_receipt_create_updates_the_vendor_invoice(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 12000, '2026-12-15');

        $receipt = app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cheque,
            'amount_paise' => 12000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 12000],
            ],
        ]);

        $invoice->refresh();

        $this->assertSame('PAY-2026-0001', $receipt->receipt_number);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(0, $invoice->balance_paise);
    }

    public function test_posting_and_cancelling_a_credit_note_updates_credited_paise_and_payment_status(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 20000, '2026-12-20');
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 2,
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 0,
            'line_total_paise' => 20000,
        ]);

        $note = app(CreditNoteService::class)->createDraft([
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['sales_invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 2],
            ],
        ]);

        app(CreditNoteService::class)->post($note);
        $invoice->refresh();

        $this->assertSame(20000, $invoice->credited_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(0, $invoice->balance_paise);

        app(CreditNoteService::class)->cancel($note->fresh(), 'Posted by mistake');
        $invoice->refresh();

        $this->assertSame(0, $invoice->credited_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(20000, $invoice->balance_paise);
        $this->assertSame(DocumentStatus::Cancelled, CreditNote::query()->first()->status);
    }

    public function test_posting_and_cancelling_a_debit_note_updates_debited_paise_and_payment_status(): void
    {
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 20000, '2026-12-20');
        PurchaseInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 2,
            'unit_cost_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 0,
            'line_total_paise' => 20000,
        ]);

        $note = app(DebitNoteService::class)->createDraft([
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['purchase_invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 2],
            ],
        ]);

        app(DebitNoteService::class)->post($note);
        $invoice->refresh();

        $this->assertSame(20000, $invoice->debited_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);

        app(DebitNoteService::class)->cancel($note->fresh(), 'Posted by mistake');
        $invoice->refresh();

        $this->assertSame(0, $invoice->debited_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(DocumentStatus::Cancelled, DebitNote::query()->first()->status);
    }

    public function test_invoice_cancellation_fails_when_active_payments_exist(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 4000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);

        $this->expectException(InvalidInvoiceStateException::class);
        $this->expectExceptionMessage('This invoice has active payments and cannot be cancelled until those payments are reversed.');

        app(SalesInvoiceService::class)->cancel($invoice->fresh(), 'Customer returned the goods');
    }

    public function test_purchase_invoice_cancellation_fails_when_active_payments_exist(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 9000, '2026-12-20');
        app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Bank,
            'amount_paise' => 9000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 9000],
            ],
        ]);

        $this->expectException(InvalidInvoiceStateException::class);
        $this->expectExceptionMessage('This invoice has active payments and cannot be cancelled until those payments are reversed.');

        app(PurchaseInvoiceService::class)->cancel($invoice->fresh(), 'Wrong vendor bill');
    }

    public function test_create_with_full_allocation_marks_the_sales_invoice_paid(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $receipt = app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 10000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
            ],
        ]);

        $invoice->refresh();

        $this->assertSame(10000, $receipt->allocated_paise);
        $this->assertSame(0, $receipt->unallocated_paise);
        $this->assertSame(10000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(0, $invoice->balance_paise);
    }

    public function test_create_allocates_oldest_sales_invoices_first(): void
    {
        $customer = Customer::factory()->create();
        $older = $this->postedUnpaidSale($customer, 6000, '2026-12-01');
        $newer = $this->postedUnpaidSale($customer, 6000, '2026-12-10');
        $allocations = app(ReceiptService::class)->suggestAllocation($customer, 9000);

        $receipt = app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Upi,
            'amount_paise' => 9000,
            'allocations' => $allocations,
        ]);

        $older->refresh();
        $newer->refresh();

        $this->assertSame(9000, $receipt->allocated_paise);
        $this->assertSame(0, $receipt->unallocated_paise);
        $this->assertSame(6000, $older->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $older->payment_status);
        $this->assertSame(3000, $newer->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $newer->payment_status);
        $this->assertSame(3000, $newer->balance_paise);
    }

    public function test_sales_payment_status_moves_from_unpaid_to_partial_to_paid(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);

        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 4000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);
        $invoice->refresh();

        $this->assertSame(4000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(6000, $invoice->balance_paise);

        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 6000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 6000],
            ],
        ]);
        $invoice->refresh();

        $this->assertSame(10000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(0, $invoice->balance_paise);
    }

    public function test_partial_credit_note_reduces_the_invoice_balance(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 20000, '2026-12-20');
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 2,
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 0,
            'line_total_paise' => 20000,
        ]);

        $note = app(CreditNoteService::class)->createDraft([
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'One damaged packet',
            'items' => [
                ['sales_invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 1],
            ],
        ]);

        app(CreditNoteService::class)->post($note);
        $invoice->refresh();

        $this->assertSame(10000, $invoice->credited_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(10000, $invoice->balance_paise);
    }

    public function test_create_rejects_allocation_to_a_cancelled_sales_invoice(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');
        $invoice->update([
            'status' => DocumentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Wrong customer',
        ]);

        try {
            app(ReceiptService::class)->create([
                'customer_id' => $customer->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 10000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
                ],
            ]);
            $this->fail('A cancelled invoice should not receive a payment.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} is not posted and cannot receive a payment.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, SalesReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_create_rejects_allocation_to_an_already_paid_sales_invoice(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20', paidPaise: 10000);

        try {
            app(ReceiptService::class)->create([
                'customer_id' => $customer->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 10000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
                ],
            ]);
            $this->fail('A paid invoice should not receive another payment.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} has no outstanding balance.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, SalesReceipt::query()->count());
        $this->assertSame(10000, $invoice->fresh()->paid_paise);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_second_sales_receipt_cannot_overpay_an_invoice(): void
    {
        $customer = Customer::factory()->create();
        $invoice = $this->postedUnpaidSale($customer, 10000, '2026-12-20');

        app(ReceiptService::class)->create([
            'customer_id' => $customer->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 10000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
            ],
        ]);

        try {
            app(ReceiptService::class)->create([
                'customer_id' => $customer->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Upi,
                'amount_paise' => 10000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
                ],
            ]);
            $this->fail('A second receipt should not overpay the same invoice.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} has no outstanding balance.",
                $exception->getMessage(),
            );
        }

        $invoice->refresh();

        $this->assertSame(1, SalesReceipt::query()->count());
        $this->assertSame(10000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_unpaid_sales_invoices_exclude_drafts_and_cancelled_invoices(): void
    {
        $customer = Customer::factory()->create();
        $posted = $this->postedUnpaidSale($customer, 8000, '2026-12-10');
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-DRAFT-0001',
            'invoice_date' => '2026-12-11',
            'grand_total_paise' => 7000,
            'paid_paise' => 0,
            'credited_paise' => 0,
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-CAN-0001',
            'status' => DocumentStatus::Cancelled,
            'invoice_date' => '2026-12-12',
            'grand_total_paise' => 9000,
            'paid_paise' => 0,
            'credited_paise' => 0,
            'posted_at' => now(),
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled unpaid bill',
        ]);

        $invoices = app(ReceiptService::class)->unpaidInvoices($customer);

        $this->assertSame([$posted->id], $invoices->pluck('id')->all());
    }

    public function test_unpaid_sales_invoices_exclude_paid_invoices_that_were_later_credited(): void
    {
        $customer = Customer::factory()->create();
        $open = $this->postedUnpaidSale($customer, 8000, '2026-12-10');
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-CREDITED-0001',
            'invoice_date' => '2026-12-11',
            'grand_total_paise' => 9000,
            'paid_paise' => 9000,
            'credited_paise' => 2000,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $invoices = app(ReceiptService::class)->unpaidInvoices($customer);

        $this->assertSame([$open->id], $invoices->pluck('id')->all());
    }

    public function test_sales_receipts_and_unpaid_invoices_are_isolated_per_company(): void
    {
        $customer = Customer::factory()->create();
        $localInvoice = $this->postedUnpaidSale($customer, 8000, '2026-12-10');
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $foreign = Customer::withoutCompanyScope(function () use ($otherCompany, $otherUser): array {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);
            $foreignCustomer = Customer::factory()->create();
            $foreignInvoice = $this->postedUnpaidSale($foreignCustomer, 12000, '2026-12-09');
            $foreignReceipt = app(ReceiptService::class)->create([
                'customer_id' => $foreignCustomer->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 2000,
            ]);

            return [$foreignCustomer, $foreignInvoice, $foreignReceipt];
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $invoices = app(ReceiptService::class)->unpaidInvoices($customer);

        $this->assertSame([$localInvoice->id], $invoices->pluck('id')->all());
        $this->assertSame(0, SalesReceipt::query()->whereKey($foreign[2]->id)->count());
        $this->assertNull(Customer::query()->find($foreign[0]->id));
        $this->assertNull(SalesInvoice::query()->find($foreign[1]->id));

        try {
            app(ReceiptService::class)->create([
                'customer_id' => $foreign[0]->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 1000,
            ]);
            $this->fail('A receipt should not be created for another company customer.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame('The selected customer is invalid.', $exception->getMessage());
        }
    }

    public function test_purchase_create_with_partial_allocation_keeps_the_remainder_as_advance(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-15');

        $receipt = app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Bank,
            'amount_paise' => 7000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);

        $invoice->refresh();

        $this->assertSame('PAY-2026-0001', $receipt->receipt_number);
        $this->assertSame(4000, $receipt->allocated_paise);
        $this->assertSame(3000, $receipt->unallocated_paise);
        $this->assertSame(4000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(6000, $invoice->balance_paise);
    }

    public function test_purchase_create_allocates_oldest_invoices_first(): void
    {
        $vendor = Vendor::factory()->create();
        $older = $this->postedUnpaidPurchase($vendor, 6000, '2026-12-01');
        $newer = $this->postedUnpaidPurchase($vendor, 6000, '2026-12-10');
        $allocations = app(ReceiptService::class)->suggestAllocation($vendor, 9000);

        app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cheque,
            'amount_paise' => 9000,
            'allocations' => $allocations,
        ]);

        $older->refresh();
        $newer->refresh();

        $this->assertSame(6000, $older->paid_paise);
        $this->assertSame(PaymentStatus::Paid, $older->payment_status);
        $this->assertSame(3000, $newer->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $newer->payment_status);
    }

    public function test_purchase_create_rejects_an_allocation_above_the_invoice_balance(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 5000, '2026-12-15');

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $vendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 6000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 6000],
                ],
            ]);
            $this->fail('An allocation above the purchase invoice balance should be rejected.');
        } catch (InvalidReceiptException $exception) {
            $this->assertStringContainsString('cannot exceed the outstanding balance', $exception->getMessage());
        }

        $this->assertSame(0, PurchaseReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
    }

    public function test_purchase_create_rejects_allocations_that_exceed_the_receipt_amount(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-15');

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $vendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 3000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
                ],
            ]);
            $this->fail('Allocations above the purchase receipt amount should be rejected.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame('Allocated amount cannot exceed the receipt amount.', $exception->getMessage());
        }

        $this->assertSame(0, PurchaseReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
    }

    public function test_purchase_cancel_reverses_allocations_and_restores_balances(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-15');
        $receipt = app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Bank,
            'amount_paise' => 10000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
            ],
        ]);

        $cancelled = app(ReceiptService::class)->cancel($receipt, 'Paid the wrong vendor');
        $invoice->refresh();

        $this->assertSame(ReceiptStatus::Cancelled, $cancelled->status);
        $this->assertNotNull(Payment::query()->first()->reversed_at);
        $this->assertSame(0, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(10000, $invoice->balance_paise);
    }

    public function test_purchase_allocate_advance_applies_unallocated_money_later(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-15');
        $receipt = app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 8000,
        ]);

        $updated = app(ReceiptService::class)->allocateAdvance($receipt, [
            ['invoice_id' => $invoice->id, 'amount_paise' => 5000],
        ]);
        $invoice->refresh();

        $this->assertSame(5000, $updated->allocated_paise);
        $this->assertSame(3000, $updated->unallocated_paise);
        $this->assertSame(5000, $invoice->paid_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
    }

    public function test_purchase_payment_status_moves_from_unpaid_to_partial_to_paid(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-15');

        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);

        app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 4000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 4000],
            ],
        ]);
        $invoice->refresh();

        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(6000, $invoice->balance_paise);

        app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Cash,
            'amount_paise' => 6000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 6000],
            ],
        ]);
        $invoice->refresh();

        $this->assertSame(PaymentStatus::Paid, $invoice->payment_status);
        $this->assertSame(0, $invoice->balance_paise);
    }

    public function test_partial_debit_note_reduces_the_purchase_invoice_balance(): void
    {
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 20000, '2026-12-20');
        PurchaseInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 2,
            'unit_cost_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 0,
            'line_total_paise' => 20000,
        ]);

        $note = app(DebitNoteService::class)->createDraft([
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'One damaged packet',
            'items' => [
                ['purchase_invoice_item_id' => $invoice->items()->first()->id, 'quantity' => 1],
            ],
        ]);

        app(DebitNoteService::class)->post($note);
        $invoice->refresh();

        $this->assertSame(10000, $invoice->debited_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(10000, $invoice->balance_paise);
    }

    public function test_purchase_create_rejects_allocation_to_a_cancelled_invoice(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-10');
        $invoice->update([
            'status' => DocumentStatus::Cancelled,
            'cancelled_at' => now(),
            'cancel_reason' => 'Wrong vendor bill',
        ]);

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $vendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 10000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
                ],
            ]);
            $this->fail('A cancelled purchase invoice should not receive a payment.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} is not posted and cannot receive a payment.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, PurchaseReceipt::query()->count());
        $this->assertSame(0, $invoice->fresh()->paid_paise);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_purchase_create_rejects_allocation_to_an_already_paid_invoice(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-12', paidPaise: 8000);

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $vendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 8000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 8000],
                ],
            ]);
            $this->fail('A paid purchase invoice should not receive another payment.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} has no outstanding balance.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(0, PurchaseReceipt::query()->count());
        $this->assertSame(8000, $invoice->fresh()->paid_paise);
        $this->assertSame(0, Payment::query()->count());
    }

    public function test_second_purchase_receipt_cannot_overpay_an_invoice(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = $this->postedUnpaidPurchase($vendor, 10000, '2026-12-15');

        app(ReceiptService::class)->create([
            'vendor_id' => $vendor->id,
            'receipt_date' => '2026-12-23',
            'method' => PaymentMethod::Bank,
            'amount_paise' => 10000,
            'allocations' => [
                ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
            ],
        ]);

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $vendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cheque,
                'amount_paise' => 10000,
                'allocations' => [
                    ['invoice_id' => $invoice->id, 'amount_paise' => 10000],
                ],
            ]);
            $this->fail('A second purchase receipt should not overpay the same invoice.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame(
                "Invoice {$invoice->invoice_number} has no outstanding balance.",
                $exception->getMessage(),
            );
        }

        $this->assertSame(1, PurchaseReceipt::query()->count());
        $this->assertSame(10000, $invoice->fresh()->paid_paise);
        $this->assertSame(1, Payment::query()->count());
    }

    public function test_unpaid_purchase_invoices_exclude_drafts_and_cancelled_invoices(): void
    {
        $vendor = Vendor::factory()->create();
        $posted = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-10');
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PINV-DRAFT-0001',
            'invoice_date' => '2026-12-11',
            'grand_total_paise' => 7000,
            'paid_paise' => 0,
            'debited_paise' => 0,
        ]);
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-CAN-0001',
            'status' => DocumentStatus::Cancelled,
            'invoice_date' => '2026-12-12',
            'grand_total_paise' => 9000,
            'paid_paise' => 0,
            'debited_paise' => 0,
            'cancelled_at' => now(),
            'cancel_reason' => 'Cancelled unpaid bill',
        ]);

        $invoices = app(ReceiptService::class)->unpaidInvoices($vendor);

        $this->assertSame([$posted->id], $invoices->pluck('id')->all());
    }

    public function test_unpaid_purchase_invoices_exclude_paid_invoices_that_were_later_debited(): void
    {
        $vendor = Vendor::factory()->create();
        $open = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-10');
        PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-DEBITED-0001',
            'invoice_date' => '2026-12-11',
            'grand_total_paise' => 9000,
            'paid_paise' => 9000,
            'debited_paise' => 2000,
            'payment_status' => PaymentStatus::Paid,
        ]);

        $invoices = app(ReceiptService::class)->unpaidInvoices($vendor);

        $this->assertSame([$open->id], $invoices->pluck('id')->all());
    }

    public function test_purchase_receipts_and_unpaid_invoices_are_isolated_per_company(): void
    {
        $vendor = Vendor::factory()->create();
        $localInvoice = $this->postedUnpaidPurchase($vendor, 8000, '2026-12-10');
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);

        $foreign = Vendor::withoutCompanyScope(function () use ($otherCompany, $otherUser): array {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);
            $foreignVendor = Vendor::factory()->create();
            $foreignInvoice = $this->postedUnpaidPurchase($foreignVendor, 12000, '2026-12-09');
            $foreignReceipt = app(ReceiptService::class)->create([
                'vendor_id' => $foreignVendor->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 2000,
            ]);

            return [$foreignVendor, $foreignInvoice, $foreignReceipt];
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $invoices = app(ReceiptService::class)->unpaidInvoices($vendor);

        $this->assertSame([$localInvoice->id], $invoices->pluck('id')->all());
        $this->assertSame(0, PurchaseReceipt::query()->whereKey($foreign[2]->id)->count());
        $this->assertNull(Vendor::query()->find($foreign[0]->id));
        $this->assertNull(PurchaseInvoice::query()->find($foreign[1]->id));

        try {
            app(ReceiptService::class)->create([
                'vendor_id' => $foreign[0]->id,
                'receipt_date' => '2026-12-23',
                'method' => PaymentMethod::Cash,
                'amount_paise' => 1000,
            ]);
            $this->fail('A purchase receipt should not be created for another company vendor.');
        } catch (InvalidReceiptException $exception) {
            $this->assertSame('The selected vendor is invalid.', $exception->getMessage());
        }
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

    private function postedUnpaidPurchase(
        Vendor $vendor,
        int $grandTotalPaise,
        string $invoiceDate,
        int $paidPaise = 0,
    ): PurchaseInvoice {
        return PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_date' => $invoiceDate,
            'subtotal_paise' => $grandTotalPaise,
            'tax_paise' => 0,
            'round_off_paise' => 0,
            'grand_total_paise' => $grandTotalPaise,
            'paid_paise' => $paidPaise,
            'debited_paise' => 0,
            'payment_status' => $paidPaise === 0
                ? PaymentStatus::Unpaid
                : ($paidPaise >= $grandTotalPaise ? PaymentStatus::Paid : PaymentStatus::Partial),
        ]);
    }
}
