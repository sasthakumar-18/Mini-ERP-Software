<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Jobs\SendOrderConfirmation;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\SalesReceipt;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class SalesInvoiceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_list_searches_filters_and_paginates(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0101',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Paid,
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-0102',
            'invoice_date' => '2026-11-01',
            'status' => DocumentStatus::Draft,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoice::factory()->count(15)->sequence(fn ($sequence) => [
            'invoice_number' => sprintf('INV-2026-%04d', $sequence->index + 200),
        ])->create([
            'invoice_date' => '2026-12-05',
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index', ['q' => 'INV-2026-0101']))
            ->assertOk()
            ->assertSee('INV-2026-0101')
            ->assertDontSee('INV-2026-0102');

        $this->get(route('sales.invoices.index', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'status' => DocumentStatus::Posted->value,
            'payment_status' => PaymentStatus::Paid->value,
        ]))
            ->assertOk()
            ->assertSee('INV-2026-0101')
            ->assertDontSee('INV-2026-0102')
            ->assertSee('Paid');

        $this->get(route('sales.invoices.index', [
            'from_date' => '2026-12-01',
            'to_date' => '2026-12-31',
            'per_page' => 10,
            'page' => 2,
        ]))
            ->assertOk()
            ->assertSee('Sales invoices')
            ->assertSee('Showing');
    }

    public function test_invoice_list_shows_payment_status_badges(): void
    {
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0201',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('INV-2026-0201')
            ->assertSee('Partial')
            ->assertSee('S.NO')
            ->assertSee('Party name');
    }

    public function test_invoice_view_page_shows_items_and_payment_status(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0301',
        ]);
        $product = Product::factory()->create(['name' => 'Assam Tea 500g']);
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'product_name' => 'Assam Tea 500g',
        ]);

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('INV-2026-0301')
            ->assertSee('Assam Tea 500g')
            ->assertSee('paid')
            ->assertSee('Total')
            ->assertSee('Credited')
            ->assertSee('Paid')
            ->assertSee('Balance')
            ->assertSee('Payment history')
            ->assertSee('Download PDF')
            ->assertSee('Print')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
    }

    public function test_invoice_view_shows_settlement_totals_and_links_payment_history_to_the_receipt(): void
    {
        $customer = Customer::factory()->create();
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0302',
            'grand_total_paise' => 20000,
            'paid_paise' => 5000,
            'credited_paise' => 3000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        $receipt = SalesReceipt::factory()->for($customer)->create([
            'receipt_number' => 'RCT-2026-0302',
            'amount_paise' => 5000,
        ]);
        Payment::factory()->create([
            'payable_type' => SalesInvoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => SalesReceipt::class,
            'receipt_id' => $receipt->id,
            'amount_paise' => 5000,
        ]);

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Total')
            ->assertSee('₹200.00')
            ->assertSee('Credited')
            ->assertSee('₹30.00')
            ->assertSee('Paid')
            ->assertSee('₹50.00')
            ->assertSee('Balance')
            ->assertSee('₹120.00')
            ->assertSee('RCT-2026-0302')
            ->assertSee(route('sales.receipts.show', $receipt), false);
    }

    public function test_draft_invoice_can_be_edited_without_changing_stock(): void
    {
        $customer = Customer::factory()->create();
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 20,
        ]);
        $invoice = SalesInvoice::factory()->for($customer)->create([
            'status' => DocumentStatus::Draft,
            'amount_received_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);
        SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 1,
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 10000,
            'line_tax_paise' => 0,
            'line_total_paise' => 10000,
        ]);

        $this->put(route('sales.invoices.update', $invoice), [
            'customer_id' => $customer->id,
            'invoice_date' => '2026-12-22',
            'notes' => 'Counter draft',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => '50.00',
        ])->assertRedirect(route('sales.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(20000, $invoice->grand_total_paise);
        $this->assertSame(5000, $invoice->amount_received_paise);
        $this->assertSame(PaymentStatus::Partial, $invoice->payment_status);
        $this->assertSame(2, $invoice->items()->first()->quantity);
        $this->assertSame(20, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_posted_invoice_cannot_be_edited(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create();

        $this->get(route('sales.invoices.edit', $invoice))
            ->assertRedirect(route('sales.invoices.show', $invoice));

        $this->put(route('sales.invoices.update', $invoice), [
            'customer_id' => $invoice->customer_id,
            'invoice_date' => '2026-12-22',
            'items' => [
                ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
            ],
            'amount_received' => '10.00',
        ])->assertForbidden();
    }

    public function test_unpaid_posted_invoice_can_be_edited_and_adjusts_stock(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'unpaid-edit@example.com',
            'customer_name' => 'Unpaid Edit',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payment_status' => PaymentStatus::Unpaid->value,
        ])->assertCreated();

        $invoice = SalesInvoice::query()->firstOrFail();

        $this->get(route('sales.invoices.edit', $invoice))->assertOk();

        $this->put(route('sales.invoices.update', $invoice), [
            'customer_id' => $invoice->customer_id,
            'invoice_date' => '2026-12-22',
            'notes' => 'Corrected unpaid bill',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'amount_received' => '0',
        ])->assertRedirect(route('sales.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(DocumentStatus::Posted, $invoice->status);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(3, $invoice->items()->first()->quantity);
        $this->assertSame(30000, $invoice->grand_total_paise);
        $this->assertSame(7, $product->fresh()->stock_on_hand);

        $this->post(route('sales.invoices.cancel', $invoice), [
            'cancel_reason' => 'Corrected bill cancelled',
        ])->assertRedirect(route('sales.invoices.show', $invoice));

        $this->assertSame(DocumentStatus::Cancelled, $invoice->fresh()->status);
        $this->assertSame(10, $product->fresh()->stock_on_hand);
    }

    public function test_unpaid_posted_invoice_update_can_change_the_rate(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'rate-edit@example.com',
            'customer_name' => 'Rate Edit',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'payment_status' => PaymentStatus::Unpaid->value,
        ])->assertCreated();

        $invoice = SalesInvoice::query()->firstOrFail();

        $this->put(route('sales.invoices.update', $invoice), [
            'customer_id' => $invoice->customer_id,
            'invoice_date' => '2026-12-22',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price' => '80.00'],
            ],
            'amount_received' => '0',
        ])->assertRedirect(route('sales.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(8000, $invoice->items()->first()->unit_price_paise);
        $this->assertSame(16000, $invoice->grand_total_paise);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(8, $product->fresh()->stock_on_hand);
    }

    public function test_partial_invoice_cannot_be_edited(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'amount_received_paise' => 1000,
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->get(route('sales.invoices.edit', $invoice))
            ->assertRedirect(route('sales.invoices.show', $invoice));

        $this->put(route('sales.invoices.update', $invoice), [
            'customer_id' => $invoice->customer_id,
            'invoice_date' => '2026-12-22',
            'items' => [
                ['product_id' => Product::factory()->create()->id, 'quantity' => 1],
            ],
            'amount_received' => '10.00',
        ])->assertForbidden();
    }

    public function test_cancelling_a_posted_paid_invoice_is_blocked_while_payments_are_active(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'cancel@example.com',
            'customer_name' => 'Cancel Customer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'amount_received' => 30000,
        ])->assertCreated();

        $invoice = SalesInvoice::query()->firstOrFail();

        $this->postJson(route('sales.invoices.cancel', $invoice), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason']);

        $this->assertSame(DocumentStatus::Posted, $invoice->fresh()->status);
        $this->assertSame(7, $product->fresh()->stock_on_hand);

        $this->postJson(route('sales.invoices.cancel', $invoice), [
            'cancel_reason' => 'Customer returned the goods',
        ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'This invoice has active payments and cannot be cancelled until those payments are reversed.');

        $invoice->refresh();
        $this->assertSame(DocumentStatus::Posted, $invoice->status);
        $this->assertNull($invoice->cancelled_at);
        $this->assertSame(7, $product->fresh()->stock_on_hand);
        $this->assertDatabaseHas('sales_invoices', [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    public function test_posted_invoice_cannot_be_hard_deleted(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create();

        $this->delete('/sales/invoices/'.$invoice->id)->assertMethodNotAllowed();

        $this->assertDatabaseHas('sales_invoices', [
            'id' => $invoice->id,
            'deleted_at' => null,
        ]);
    }

    public function test_print_layout_renders_an_a4_invoice(): void
    {
        $this->company->update([
            'name' => 'Nilgiri Traders',
            'address' => '12 Market Road, Coimbatore',
            'gstin' => '33AAAAA0000A1Z5',
        ]);

        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0401',
        ]);
        SalesInvoiceItem::factory()->for($invoice)->create();

        $this->get(route('sales.invoices.print', $invoice))
            ->assertOk()
            ->assertSee('INV-2026-0401')
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('GSTIN: 33AAAAA0000A1Z5');

        $invoice->load(['customer', 'items', 'company']);
        $html = view('pdf.sales-invoice', [
            'invoice' => $invoice,
            'company' => $invoice->company,
        ])->render();

        $this->assertStringContainsString('Nilgiri Traders', $html);
        $this->assertStringContainsString('12 Market Road, Coimbatore', $html);
        $this->assertStringContainsString('GSTIN: 33AAAAA0000A1Z5', $html);
    }

    public function test_invoice_list_escapes_html_in_the_customer_name(): void
    {
        $customer = Customer::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-0501',
            'invoice_date' => '2026-12-10',
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $response = $this->get(route('sales.invoices.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_invoice_list_shows_draft_actions_in_the_action_menu(): void
    {
        $invoice = SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0601',
            'invoice_date' => '2026-12-10',
            'status' => DocumentStatus::Draft,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('data-action-menu', false)
            ->assertSee('Actions for INV-2026-0601')
            ->assertSee(route('sales.invoices.show', $invoice), false)
            ->assertSee(route('sales.invoices.edit', $invoice), false)
            ->assertSee(route('sales.invoices.print', $invoice), false)
            ->assertSee('Delete')
            ->assertSee(route('sales.invoices.cancel', $invoice), false)
            ->assertDontSee('Download PDF')
            ->assertDontSee('Create Credit Note');
    }

    public function test_invoice_list_shows_posted_actions_in_the_action_menu(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0602',
            'invoice_date' => '2026-12-10',
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee(route('sales.invoices.show', $invoice), false)
            ->assertSee(route('sales.invoices.print', $invoice), false)
            ->assertSee(route('sales.invoices.pdf', $invoice), false)
            ->assertSee('Download PDF')
            ->assertSee('Create Credit Note')
            ->assertSee(route('sales.credit-notes.create', ['sales_invoice_id' => $invoice->id]), false)
            ->assertSee('>Cancel</span>', false)
            ->assertSee(route('sales.invoices.cancel', $invoice), false)
            ->assertSee('Edit')
            ->assertSee('aria-disabled="true"', false)
            ->assertDontSee(route('sales.invoices.edit', $invoice), false)
            ->assertDontSee('Delete')
            ->assertDontSee('Receive Payment');
    }

    public function test_invoice_list_shows_receive_payment_for_a_posted_invoice_with_a_balance(): void
    {
        $customer = Customer::factory()->create();
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0607',
            'invoice_date' => '2026-12-10',
            'paid_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('Receive Payment')
            ->assertSee(e(route('sales.receipts.create', [
                'customer_id' => $customer->id,
                'invoice_id' => $invoice->id,
            ])), false);
    }

    public function test_invoice_list_shows_edit_for_an_unpaid_posted_invoice(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0606',
            'invoice_date' => '2026-12-10',
            'amount_received_paise' => 0,
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee(route('sales.invoices.edit', $invoice), false)
            ->assertSee('Edit');
    }

    public function test_invoice_list_shows_cancelled_actions_in_the_action_menu(): void
    {
        $invoice = SalesInvoice::factory()->cancelled()->create([
            'invoice_number' => 'INV-2026-0603',
            'invoice_date' => '2026-12-10',
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee(route('sales.invoices.show', $invoice), false)
            ->assertSee(route('sales.invoices.print', $invoice), false)
            ->assertDontSee(route('sales.invoices.edit', $invoice), false)
            ->assertDontSee(route('sales.invoices.pdf', $invoice), false)
            ->assertDontSee('Download PDF')
            ->assertDontSee('Create Credit Note')
            ->assertDontSee('Delete')
            ->assertDontSee(route('sales.invoices.cancel', $invoice), false);
    }

    public function test_cashier_invoice_list_hides_restricted_actions(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $draft = SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0604',
            'invoice_date' => '2026-12-10',
            'status' => DocumentStatus::Draft,
        ]);
        $posted = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0605',
            'invoice_date' => '2026-12-10',
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee(route('sales.invoices.show', $draft), false)
            ->assertSee(route('sales.invoices.print', $draft), false)
            ->assertSee(route('sales.invoices.show', $posted), false)
            ->assertSee(route('sales.invoices.pdf', $posted), false)
            ->assertDontSee(route('sales.invoices.edit', $draft), false)
            ->assertDontSee('Delete')
            ->assertDontSee('Create Credit Note')
            ->assertDontSee('Receive Payment')
            ->assertDontSee(route('sales.invoices.cancel', $draft), false)
            ->assertDontSee(route('sales.invoices.cancel', $posted), false);
    }
}
