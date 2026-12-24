<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\Payment;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\PurchaseReceipt;
use App\Models\StockMovement;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class PurchaseInvoiceManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_invoice_list_searches_by_vendor_bill_number(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Supplies']);
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'DRAFT-1',
            'vendor_bill_number' => 'VB-1001',
        ]);
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'DRAFT-2',
            'vendor_bill_number' => 'VB-2002',
        ]);

        $this->get(route('purchases.invoices.index', ['q' => 'VB-1001']))
            ->assertOk()
            ->assertSee('DRAFT-1')
            ->assertDontSee('DRAFT-2');
    }

    public function test_edit_page_renders_the_add_page_layout_with_unit_cost_tax_and_totals(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Supplies']);
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'tax_percent' => 18,
            'stock_on_hand' => 12,
        ]);
        $invoice = PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0001',
            'status' => DocumentStatus::Draft,
            'vendor_bill_number' => 'VB-EDIT-PAGE',
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->for($product)->create([
            'product_name' => 'Assam Tea 500g',
            'quantity' => 2,
            'unit_cost_paise' => 5000,
            'tax_percent' => 18,
            'line_subtotal_paise' => 10000,
            'line_tax_paise' => 1800,
            'line_total_paise' => 11800,
        ]);

        $this->get(route('purchases.invoices.edit', $invoice))
            ->assertOk()
            ->assertSee('Edit PUR-2026-0001')
            ->assertSee('Add Line Item')
            ->assertSee('Unit cost')
            ->assertSee('Tax')
            ->assertSee('Amount')
            ->assertSee('Total QTY')
            ->assertSee('Order Summary')
            ->assertSee('Update invoice')
            ->assertSee('Close')
            ->assertSee('Assam Tea 500g')
            ->assertSee('Nilgiri Supplies')
            ->assertSee(route('purchases.invoices.update', $invoice), false);
    }

    public function test_create_page_renders_dynamic_product_rows_and_unit_cost(): void
    {
        Vendor::factory()->create(['name' => 'Nilgiri Supplies']);
        Product::factory()->create(['name' => 'Assam Tea 500g']);

        $this->get(route('purchases.invoices.create'))
            ->assertOk()
            ->assertSee('New Purchase Invoice')
            ->assertSee('Add Line Item')
            ->assertSee('Unit cost')
            ->assertSee('Order Summary')
            ->assertSee('Ledger Outstanding')
            ->assertSee('Close')
            ->assertSee(route('purchases.invoices.index'), false)
            ->assertSee('Nilgiri Supplies')
            ->assertSee('Assam Tea 500g');
    }

    public function test_draft_invoice_is_created_with_totals_and_without_changing_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'code' => 'TEA-500',
            'name' => 'Assam Tea 500g',
            'tax_percent' => 18,
            'stock_on_hand' => 10,
        ]);

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-1001',
            'invoice_date' => '2026-12-23',
            'notes' => 'Weekly restock',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => '19.99'],
                ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => '25.00'],
            ],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::query()->firstOrFail();
        $this->assertSame('DRAFT-'.$invoice->id, $invoice->invoice_number);
        $this->assertSame(DocumentStatus::Draft, $invoice->status);
        $this->assertSame(3998, $invoice->subtotal_paise);
        $this->assertSame(720, $invoice->tax_paise);
        $this->assertSame(-18, $invoice->round_off_paise);
        $this->assertSame(4700, $invoice->grand_total_paise);
        $this->assertSame(1, $invoice->items()->count());
        $this->assertSame(2, $invoice->items()->first()->quantity);
        $this->assertSame(1999, $invoice->items()->first()->unit_cost_paise);
        $this->assertSame('TEA-500', $invoice->items()->first()->product_code);
        $this->assertSame('Assam Tea 500g', $invoice->items()->first()->product_name);
        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_duplicate_vendor_bill_number_returns_a_friendly_validation_message(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create();
        PurchaseInvoice::factory()->for($vendor)->create([
            'vendor_bill_number' => 'VB-1001',
        ]);

        $this->postJson(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-1001',
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => '10.00'],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['vendor_bill_number'])
            ->assertJsonPath('errors.vendor_bill_number.0', 'This vendor bill number is already used for the selected vendor.');

        $this->assertSame(1, PurchaseInvoice::query()->count());
    }

    public function test_same_vendor_bill_number_is_allowed_for_a_different_vendor(): void
    {
        $firstVendor = Vendor::factory()->create();
        $secondVendor = Vendor::factory()->create();
        $product = Product::factory()->create();
        PurchaseInvoice::factory()->for($firstVendor)->create([
            'vendor_bill_number' => 'VB-1001',
        ]);

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $secondVendor->id,
            'vendor_bill_number' => 'VB-1001',
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1, 'unit_cost' => '10.00'],
            ],
        ])->assertRedirect();

        $this->assertSame(2, PurchaseInvoice::query()->where('vendor_bill_number', 'VB-1001')->count());
    }

    public function test_store_returns_422_when_items_are_missing(): void
    {
        $vendor = Vendor::factory()->create();

        $this->postJson(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'invoice_date' => '2026-12-23',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['items']);
    }

    public function test_draft_invoice_can_be_edited_without_changing_stock(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 20,
        ]);
        $invoice = PurchaseInvoice::factory()->for($vendor)->create([
            'status' => DocumentStatus::Draft,
            'vendor_bill_number' => 'VB-1001',
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 1,
            'unit_cost_paise' => 10000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 10000,
            'line_tax_paise' => 0,
            'line_total_paise' => 10000,
        ]);

        $this->put(route('purchases.invoices.update', $invoice), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-1001',
            'invoice_date' => '2026-12-22',
            'notes' => 'Updated draft',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_cost' => '100.00'],
            ],
        ])->assertRedirect(route('purchases.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(20000, $invoice->grand_total_paise);
        $this->assertSame(2, $invoice->items()->first()->quantity);
        $this->assertSame(20, $product->fresh()->stock_on_hand);
        $this->assertSame(0, StockMovement::query()->count());
    }

    public function test_paid_posted_invoice_cannot_be_edited(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create([
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->get(route('purchases.invoices.edit', $invoice))
            ->assertRedirect(route('purchases.invoices.show', $invoice));

        $this->put(route('purchases.invoices.update', $invoice), [
            'vendor_id' => $invoice->vendor_id,
            'invoice_date' => '2026-12-22',
            'items' => [
                ['product_id' => Product::factory()->create()->id, 'quantity' => 1, 'unit_cost' => '10.00'],
            ],
        ])->assertForbidden();
    }

    public function test_unpaid_posted_invoice_can_be_edited_and_adjusts_stock(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = PurchaseInvoice::factory()->for($vendor)->create([
            'status' => DocumentStatus::Draft,
            'vendor_bill_number' => 'VB-EDIT-1',
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->for($product)->create([
            'quantity' => 4,
            'unit_cost_paise' => 5000,
            'tax_percent' => 0,
            'line_subtotal_paise' => 20000,
            'line_tax_paise' => 0,
            'line_total_paise' => 20000,
        ]);

        $this->post(route('purchases.invoices.post', $invoice))->assertRedirect();
        $this->assertSame(14, $product->fresh()->stock_on_hand);

        $this->get(route('purchases.invoices.edit', $invoice))->assertOk();

        $this->put(route('purchases.invoices.update', $invoice), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-EDIT-1',
            'invoice_date' => '2026-12-22',
            'notes' => 'Corrected posted purchase',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 6, 'unit_cost' => '50.00'],
            ],
        ])->assertRedirect(route('purchases.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(DocumentStatus::Posted, $invoice->status);
        $this->assertSame(PaymentStatus::Unpaid, $invoice->payment_status);
        $this->assertSame(6, $invoice->items()->first()->quantity);
        $this->assertSame(16, $product->fresh()->stock_on_hand);
    }

    public function test_partial_purchase_invoice_cannot_be_edited(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create([
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->get(route('purchases.invoices.edit', $invoice))
            ->assertRedirect(route('purchases.invoices.show', $invoice));

        $this->put(route('purchases.invoices.update', $invoice), [
            'vendor_id' => $invoice->vendor_id,
            'invoice_date' => '2026-12-22',
            'items' => [
                ['product_id' => Product::factory()->create()->id, 'quantity' => 1, 'unit_cost' => '10.00'],
            ],
        ])->assertForbidden();
    }

    public function test_posting_assigns_a_pur_number_and_adds_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-3003',
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 4, 'unit_cost' => '50.00'],
            ],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::query()->firstOrFail();

        $this->post(route('purchases.invoices.post', $invoice))
            ->assertRedirect(route('purchases.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame('PUR-2026-0001', $invoice->invoice_number);
        $this->assertSame(DocumentStatus::Posted, $invoice->status);
        $this->assertNotNull($invoice->posted_at);
        $this->assertSame(14, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Purchase, StockMovement::query()->first()->type);
        $this->assertSame(4, StockMovement::query()->first()->quantity_change);
        $this->assertSame(14, StockMovement::query()->first()->stock_after);
    }

    public function test_cancelling_a_posted_invoice_requires_a_reason_and_reverses_stock(): void
    {
        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3, 'unit_cost' => '20.00'],
            ],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::query()->firstOrFail();
        $this->post(route('purchases.invoices.post', $invoice))->assertRedirect();

        $this->postJson(route('purchases.invoices.cancel', $invoice), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason']);

        $this->assertSame(DocumentStatus::Posted, $invoice->fresh()->status);
        $this->assertSame(13, $product->fresh()->stock_on_hand);

        $this->post(route('purchases.invoices.cancel', $invoice), [
            'cancel_reason' => 'Wrong vendor bill',
        ])->assertRedirect(route('purchases.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(DocumentStatus::Cancelled, $invoice->status);
        $this->assertSame('Wrong vendor bill', $invoice->cancel_reason);
        $this->assertNotNull($invoice->cancelled_at);
        $this->assertNull($invoice->deleted_at);
        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Reversal, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(-3, StockMovement::query()->latest('id')->first()->quantity_change);
        $this->assertDatabaseHas('purchase_invoices', [
            'id' => $invoice->id,
            'invoice_number' => $invoice->invoice_number,
        ]);
    }

    public function test_cancelling_a_posted_invoice_is_rejected_when_stock_was_already_sold(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $vendor = Vendor::factory()->create();
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5, 'unit_cost' => '20.00'],
            ],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::query()->firstOrFail();
        $this->post(route('purchases.invoices.post', $invoice))->assertRedirect();

        $this->postJson('/api/orders', [
            'customer_email' => 'buyer@example.com',
            'customer_name' => 'Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
            'amount_received' => 50000,
        ])->assertCreated();

        $this->postJson(route('purchases.invoices.cancel', $invoice), [
            'cancel_reason' => 'Cannot reverse sold stock',
        ])->assertUnprocessable();

        $this->assertSame(DocumentStatus::Posted, $invoice->fresh()->status);
        $this->assertSame(0, $product->fresh()->stock_on_hand);
    }

    public function test_posted_invoice_cannot_be_hard_deleted(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create();

        $this->delete('/purchases/invoices/'.$invoice->id)->assertMethodNotAllowed();

        $this->assertDatabaseHas('purchase_invoices', [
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

        $invoice = PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-0401',
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->create();

        $this->get(route('purchases.invoices.print', $invoice))
            ->assertOk()
            ->assertSee('PUR-2026-0401')
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('GSTIN: 33AAAAA0000A1Z5');

        $invoice->load(['vendor', 'items', 'company']);
        $html = view('pdf.purchase-invoice', [
            'invoice' => $invoice,
            'company' => $invoice->company,
        ])->render();

        $this->assertStringContainsString('Nilgiri Traders', $html);
        $this->assertStringContainsString('12 Market Road, Coimbatore', $html);
        $this->assertStringContainsString('GSTIN: 33AAAAA0000A1Z5', $html);
    }

    public function test_invoice_view_shows_settlement_totals_and_payment_history(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0302',
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'payment_status' => PaymentStatus::Partial,
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->create();
        $receipt = PurchaseReceipt::factory()->for($vendor)->create([
            'receipt_number' => 'PAY-2026-0302',
            'amount_paise' => 10000,
        ]);
        Payment::factory()->create([
            'payable_type' => PurchaseInvoice::class,
            'payable_id' => $invoice->id,
            'receipt_type' => PurchaseReceipt::class,
            'receipt_id' => $receipt->id,
            'amount_paise' => 10000,
        ]);

        $this->get(route('purchases.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Total')
            ->assertSee('₹300.00')
            ->assertSee('Debited')
            ->assertSee('₹50.00')
            ->assertSee('Paid')
            ->assertSee('₹100.00')
            ->assertSee('Balance')
            ->assertSee('₹150.00')
            ->assertSee('Payment history')
            ->assertSee('PAY-2026-0302')
            ->assertSee(route('purchases.receipts.show', $receipt), false);
    }

    public function test_invoice_list_shows_make_payment_for_a_posted_invoice_with_a_balance(): void
    {
        $vendor = Vendor::factory()->create();
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0608',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('purchases.invoices.index'))
            ->assertOk()
            ->assertSee('Make Payment')
            ->assertSee(e(route('purchases.receipts.create', [
                'vendor_id' => $vendor->id,
                'invoice_id' => $invoice->id,
            ])), false);
    }

    public function test_invoice_list_shows_edit_for_an_unpaid_posted_invoice(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-0601',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('purchases.invoices.index'))
            ->assertOk()
            ->assertSee(route('purchases.invoices.edit', $invoice), false)
            ->assertSee('Edit');
    }

    public function test_invoice_list_disables_edit_for_a_paid_invoice(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-0602',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->travelTo('2026-12-23 10:00:00');

        $this->get(route('purchases.invoices.index'))
            ->assertOk()
            ->assertSee('Edit')
            ->assertSee('aria-disabled="true"', false)
            ->assertDontSee(route('purchases.invoices.edit', $invoice), false);
    }

    public function test_invoice_pdf_downloads_as_a_pdf_file(): void
    {
        $invoice = PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-0099',
        ]);
        PurchaseInvoiceItem::factory()->for($invoice)->create();

        $response = $this->get(route('purchases.invoices.pdf', $invoice));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_invoice_list_escapes_html_in_the_vendor_name(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0501',
        ]);

        $response = $this->get(route('purchases.invoices.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
