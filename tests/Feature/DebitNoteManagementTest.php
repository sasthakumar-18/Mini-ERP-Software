<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\StockMovementType;
use App\Models\DebitNote;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use App\Models\StockMovement;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebitNoteManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_create_page_lists_posted_invoices_and_remaining_quantities(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 5);

        $this->get(route('purchases.debit-notes.create'))
            ->assertOk()
            ->assertSee('New Debit Note')
            ->assertSee($invoice->invoice_number)
            ->assertSee('Select a posted purchase invoice to load returnable items.');

        $this->get(route('purchases.debit-notes.create', ['purchase_invoice_id' => $invoice->id]))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('Remaining')
            ->assertSee('Order Summary')
            ->assertSee('Close')
            ->assertSee('5');
    }

    public function test_draft_debit_note_snapshots_purchase_cost_without_changing_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $product = Product::factory()->create([
            'code' => 'TEA-500',
            'name' => 'Assam Tea 500g',
            'tax_percent' => 18,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 2, '19.99');
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged cartons',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $note = DebitNote::query()->firstOrFail();
        $this->assertSame('DRAFT-'.$note->id, $note->note_number);
        $this->assertSame(DocumentStatus::Draft, $note->status);
        $this->assertSame($invoice->id, $note->purchase_invoice_id);
        $this->assertSame($invoice->vendor_id, $note->vendor_id);
        $this->assertSame(3998, $note->subtotal_paise);
        $this->assertSame(720, $note->tax_paise);
        $this->assertSame(-18, $note->round_off_paise);
        $this->assertSame(4700, $note->total_paise);
        $this->assertSame(1999, $note->items()->first()->unit_cost_paise);
        $this->assertSame('18.00', (string) $note->items()->first()->tax_percent);
        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_debit_note_cannot_be_created_against_a_draft_purchase_invoice(): void
    {
        $invoice = PurchaseInvoice::factory()->create();
        $item = PurchaseInvoiceItem::factory()->for($invoice)->create();

        $this->postJson(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged cartons',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 1],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['purchase_invoice_id'])
            ->assertJsonPath(
                'errors.purchase_invoice_id.0',
                'Debit notes can only be created against a posted purchase invoice.',
            );

        $this->assertSame(0, DebitNote::query()->count());
    }

    public function test_return_quantity_cannot_exceed_purchased_minus_already_returned(): void
    {
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 5);
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'First return',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $firstNote = DebitNote::query()->firstOrFail();
        $this->post(route('purchases.debit-notes.post', $firstNote))->assertRedirect();

        $response = $this->postJson(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Second return',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 4],
            ],
        ]);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.quantity']);
        $this->assertSame(
            'Return quantity cannot exceed the remaining purchased quantity (3).',
            $response->json('errors')['items.0.quantity'][0],
        );

        $this->assertSame(1, DebitNote::query()->count());
    }

    public function test_draft_debit_notes_do_not_reduce_remaining_quantity(): void
    {
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 5);
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Draft return',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 5],
            ],
        ])->assertRedirect();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Another draft return',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 5],
            ],
        ])->assertRedirect();

        $this->assertSame(2, DebitNote::query()->count());
    }

    public function test_posting_assigns_a_dn_number_and_deducts_stock(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 4);
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged cartons',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 3],
            ],
        ])->assertRedirect();

        $note = DebitNote::query()->firstOrFail();

        $this->post(route('purchases.debit-notes.post', $note))
            ->assertRedirect(route('purchases.debit-notes.show', $note));

        $note->refresh();
        $this->assertSame('DN-2026-0001', $note->note_number);
        $this->assertSame(DocumentStatus::Posted, $note->status);
        $this->assertNotNull($note->posted_at);
        $this->assertSame(1, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::DebitNote, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(-3, StockMovement::query()->latest('id')->first()->quantity_change);
        $this->assertSame(1, StockMovement::query()->latest('id')->first()->stock_after);
    }

    public function test_posting_fails_when_stock_would_go_below_zero(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 5);
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged cartons',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 4],
            ],
        ])->assertRedirect();

        $note = DebitNote::query()->firstOrFail();
        $product->update(['stock_on_hand' => 2]);

        $this->postJson(route('purchases.debit-notes.post', $note))
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Insufficient stock for Assam Tea 500g. Available quantity: 2.')
            ->assertJsonPath('errors.items.0', 'Insufficient stock for Assam Tea 500g. Available quantity: 2.');

        $note->refresh();
        $this->assertSame(DocumentStatus::Draft, $note->status);
        $this->assertSame('DRAFT-'.$note->id, $note->note_number);
        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertSame(1, StockMovement::query()->count());
    }

    public function test_cancelling_a_posted_debit_note_requires_a_reason_and_reverses_stock(): void
    {
        $product = Product::factory()->create([
            'tax_percent' => 0,
            'stock_on_hand' => 0,
        ]);
        $invoice = $this->postPurchase($product, 3);
        $item = $invoice->items->first();

        $this->post(route('purchases.debit-notes.store'), [
            'purchase_invoice_id' => $invoice->id,
            'note_date' => '2026-12-23',
            'reason' => 'Damaged cartons',
            'items' => [
                ['purchase_invoice_item_id' => $item->id, 'quantity' => 2],
            ],
        ])->assertRedirect();

        $note = DebitNote::query()->firstOrFail();
        $this->post(route('purchases.debit-notes.post', $note))->assertRedirect();

        $this->postJson(route('purchases.debit-notes.cancel', $note), [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['cancel_reason']);

        $this->assertSame(DocumentStatus::Posted, $note->fresh()->status);
        $this->assertSame(1, $product->fresh()->stock_on_hand);

        $this->post(route('purchases.debit-notes.cancel', $note), [
            'cancel_reason' => 'Returned to stock by mistake',
        ])->assertRedirect(route('purchases.debit-notes.show', $note));

        $note->refresh();
        $this->assertSame(DocumentStatus::Cancelled, $note->status);
        $this->assertSame('Returned to stock by mistake', $note->cancel_reason);
        $this->assertNotNull($note->cancelled_at);
        $this->assertNull($note->deleted_at);
        $this->assertSame(3, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Reversal, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(2, StockMovement::query()->latest('id')->first()->quantity_change);
        $this->assertDatabaseHas('debit_notes', [
            'id' => $note->id,
            'note_number' => $note->note_number,
        ]);
    }

    public function test_print_layout_renders_an_a4_debit_note(): void
    {
        $this->company->update([
            'name' => 'Nilgiri Traders',
            'address' => '12 Market Road, Coimbatore',
            'gstin' => '33AAAAA0000A1Z5',
        ]);

        $note = DebitNote::factory()->posted()->create([
            'note_number' => 'DN-2026-0401',
        ]);

        $this->get(route('purchases.debit-notes.print', $note))
            ->assertOk()
            ->assertSee('DN-2026-0401')
            ->assertSee('Print A4')
            ->assertSee('size: A4', false)
            ->assertSee('Nilgiri Traders')
            ->assertSee('12 Market Road, Coimbatore')
            ->assertSee('GSTIN: 33AAAAA0000A1Z5');

        $note->load(['vendor', 'purchaseInvoice', 'items', 'company']);
        $html = view('pdf.debit-note', [
            'note' => $note,
            'company' => $note->company,
        ])->render();

        $this->assertStringContainsString('Nilgiri Traders', $html);
        $this->assertStringContainsString('12 Market Road, Coimbatore', $html);
        $this->assertStringContainsString('GSTIN: 33AAAAA0000A1Z5', $html);
    }

    public function test_debit_note_pdf_downloads_as_a_pdf_file(): void
    {
        $note = DebitNote::factory()->posted()->create([
            'note_number' => 'DN-2026-0099',
        ]);

        $response = $this->get(route('purchases.debit-notes.pdf', $note));

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function test_debit_note_list_escapes_html_in_the_vendor_name(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        $invoice = PurchaseInvoice::factory()->posted()->for($vendor)->create();
        DebitNote::factory()->posted()->for($invoice)->create([
            'note_number' => 'DN-2026-0501',
            'vendor_id' => $vendor->id,
        ]);

        $response = $this->get(route('purchases.debit-notes.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }

    private function postPurchase(Product $product, int $quantity, string $unitCost = '20.00'): PurchaseInvoice
    {
        $vendor = Vendor::factory()->create();

        $this->post(route('purchases.invoices.store'), [
            'vendor_id' => $vendor->id,
            'vendor_bill_number' => 'VB-'.$product->id,
            'invoice_date' => '2026-12-23',
            'items' => [
                ['product_id' => $product->id, 'quantity' => $quantity, 'unit_cost' => $unitCost],
            ],
        ])->assertRedirect();

        $invoice = PurchaseInvoice::query()->latest('id')->firstOrFail();
        $this->post(route('purchases.invoices.post', $invoice))->assertRedirect();

        return $invoice->fresh(['items']);
    }
}
