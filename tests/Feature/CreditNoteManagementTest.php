<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CreditNoteManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_page_lists_posted_invoices_and_remaining_quantities(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 5);

        $this->get(route('sales.credit-notes.create'))
            ->assertOk()
            ->assertSee('New Credit Note')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Select a posted sales invoice to load returnable items.');

        $this->get(route('sales.credit-notes.create', ['sales_invoice_id' => $invoice->id]))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('Remaining')
            ->assertSee('Order Summary')
            ->assertSee('Close')
            ->assertSee('5');
    }

    public function test_draft_credit_note_snapshots_sale_price_without_changing_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $product = Product::factory()->create([
            'code' => 'TEA-500',
            'name' => 'Assam Tea 500g',
            'unit_price_paise' => 1999,
            'tax_percent' => 18,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 2);
        $item = $invoice->items->first();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $note = CreditNote::query()->firstOrFail();
        $this->assertSame('DRAFT-'.$note->id, $note->note_number);
        $this->assertSame(DocumentStatus::Draft, $note->status);
        $this->assertSame($invoice->id, $note->sales_invoice_id);
        $this->assertSame($invoice->customer_id, $note->customer_id);
        $this->assertSame(3998, $note->subtotal_paise);
        $this->assertSame(720, $note->tax_paise);
        $this->assertSame(-18, $note->round_off_paise);
        $this->assertSame(4700, $note->total_paise);
        $this->assertSame(1999, $note->items()->first()->unit_price_paise);
        $this->assertSame('18.00', (string) $note->items()->first()->tax_percent);
        $this->assertSame(8, $product->fresh()->stock_on_hand);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_credit_note_cannot_be_created_against_a_draft_sales_invoice(): void
    {
        $invoice = SalesInvoice::factory()->create();
        $item = SalesInvoiceItem::factory()->for($invoice)->create();

        $this->postJson(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['sales_invoice_id'])
            ->assertJsonPath(
                'errors.sales_invoice_id.0',
                'Credit notes can only be created against a posted sales invoice.',
            );

        $this->assertSame(0, CreditNote::query()->count());
    }

    public function test_return_quantity_cannot_exceed_sold_minus_already_credited(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 5);
        $item = $invoice->items->first();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'First return',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $firstNote = CreditNote::query()->firstOrFail();
        $this->post(route('sales.credit-notes.post', $firstNote))->assertRedirect();

        $response = $this->postJson(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Second return',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 4],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);
        $this->assertSame(
            'Return quantity cannot exceed the remaining sold quantity (3).',
            $response->json('errors')['items.0.quantity'][0],
        );

        $this->assertSame(1, CreditNote::query()->count());
    }

    public function test_draft_credit_notes_do_not_reduce_remaining_quantity(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 5);
        $item = $invoice->items->first();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Draft return',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 5],
            ],
        ])->assertRedirect();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Another draft return',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 5],
            ],
        ])->assertRedirect();

        $this->assertSame(2, CreditNote::query()->count());
    }

    public function test_posting_assigns_a_cn_number_and_adds_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 4);
        $item = $invoice->items->first();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 3],
            ],
        ])->assertRedirect();

        $note = CreditNote::query()->firstOrFail();

        $this->post(route('sales.credit-notes.post', $note))
            ->assertRedirect(route('sales.credit-notes.show', $note));

        $note->refresh();
        $this->assertSame('CN-2026-0001', $note->note_number);
        $this->assertSame(DocumentStatus::Posted, $note->status);
        $this->assertNotNull($note->posted_at);
        $this->assertSame(9, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::CreditNote, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(3, StockMovement::query()->latest('id')->first()->quantity_change);
        $this->assertSame(9, StockMovement::query()->latest('id')->first()->stock_after);
    }

    public function test_cancelling_a_posted_credit_note_requires_a_reason_and_reverses_stock(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);
        $invoice = $this->postSale($product, 3);
        $item = $invoice->items->first();

        $this->post(route('sales.credit-notes.store'), [
            'sales_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged packets',
            'items' => [
                ['sales_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $note = CreditNote::query()->firstOrFail();
        $this->post(route('sales.credit-notes.post', $note))->assertRedirect();

        $this->postJson(route('sales.credit-notes.cancel', $note), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason']);

        $this->assertSame(DocumentStatus::Posted, $note->fresh()->status);
        $this->assertSame(9, $product->fresh()->stock_on_hand);

        $this->post(route('sales.credit-notes.cancel', $note), [
            'cancel_reason' => 'Returned to customer by mistake',
        ])->assertRedirect(route('sales.credit-notes.show', $note));

        $note->refresh();
        $this->assertSame(DocumentStatus::Cancelled, $note->status);
        $this->assertSame('Returned to customer by mistake', $note->cancel_reason);
        $this->assertNotNull($note->cancelled_at);
        $this->assertNull($note->deleted_at);
        $this->assertSame(7, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Reversal, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(-2, StockMovement::query()->latest('id')->first()->quantity_change);
        $this->assertDatabaseHas('credit_notes', [
            'id' => $note->id,
            'note_number' => $note->note_number,
        ]);
    }

    public function test_print_layout_renders_an_a4_credit_note(): void
    {
        $this->company->update([
            'name' => 'Nilgiri Traders',
            'address' => '12 Market Road, Coimbatore',
            'gstin' => '33AAAAA0000A1Z5',
        ]);

        $note = CreditNote::factory()->posted()->create([
            'note_number' => 'CN-2026-0401',
        ]);

        $this->get(route('sales.credit-notes.print', $note))
            ->assertOk()
            ->assertSee('CN-2026-0401')
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('GSTIN: 33AAAAA0000A1Z5');

        $note->load(['customer', 'salesInvoice', 'items', 'company']);
        $html = view('pdf.credit-note', [
            'note' => $note,
            'company' => $note->company,
        ])->render();

        $this->assertStringContainsString('Nilgiri Traders', $html);
        $this->assertStringContainsString('12 Market Road, Coimbatore', $html);
        $this->assertStringContainsString('GSTIN: 33AAAAA0000A1Z5', $html);
    }

    public function test_credit_note_pdf_downloads_as_a_pdf_file(): void
    {
        $note = CreditNote::factory()->posted()->create([
            'note_number' => 'CN-2026-0099',
        ]);

        $response = $this->get(route('sales.credit-notes.pdf', $note));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_credit_note_list_escapes_html_in_the_customer_name(): void
    {
        $customer = Customer::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        $invoice = SalesInvoice::factory()->posted()->for($customer)->create();
        CreditNote::factory()->posted()->for($invoice)->create([
            'note_number' => 'CN-2026-0501',
            'customer_id' => $customer->id,
        ]);

        $response = $this->get(route('sales.credit-notes.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    public function test_sales_invoice_view_shows_linked_credit_notes(): void
    {
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0601',
        ]);
        CreditNote::factory()->posted()->for($invoice)->create([
            'note_number' => 'CN-2026-0601',
            'customer_id' => $invoice->customer_id,
        ]);

        $this->get(route('sales.invoices.show', $invoice))
            ->assertOk()
            ->assertSee('Credit notes')
            ->assertSee('CN-2026-0601')
            ->assertSee('Credit note');
    }

    private function postSale(Product $product, int $quantity): SalesInvoice
    {
        Queue::fake([SendOrderConfirmation::class]);

        $this->postJson('/api/orders', [
            'customer_email' => 'credit-'.$product->id.'@example.com',
            'customer_name' => 'Credit Customer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity],
            ],
            'amount_received' => $product->unit_price_paise * $quantity * 2,
        ])->assertCreated();

        return SalesInvoice::query()->latest('id')->firstOrFail()->load('items');
    }
}
