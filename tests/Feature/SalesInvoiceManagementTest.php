<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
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
            'invoice_date' => '2026-10-01',
        ]);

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

        $this->get(route('sales.invoices.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('Sales invoices');
    }

    public function test_invoice_list_shows_payment_status_badges(): void
    {
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0201',
            'payment_status' => PaymentStatus::Partial,
        ]);

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('INV-2026-0201')
            ->assertSee('Partial');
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
            ->assertSee('Download PDF')
            ->assertSee('Print');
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

    public function test_cancelling_a_posted_invoice_requires_a_reason_and_reverses_stock(): void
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

        $this->post(route('sales.invoices.cancel', $invoice), [
            'cancel_reason' => 'Customer returned the goods',
        ])->assertRedirect(route('sales.invoices.show', $invoice));

        $invoice->refresh();
        $this->assertSame(DocumentStatus::Cancelled, $invoice->status);
        $this->assertSame('Customer returned the goods', $invoice->cancel_reason);
        $this->assertNotNull($invoice->cancelled_at);
        $this->assertNull($invoice->deleted_at);
        $this->assertSame(10, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Reversal, StockMovement::query()->latest('id')->first()->type);
        $this->assertSame(3, StockMovement::query()->latest('id')->first()->quantity_change);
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
        $invoice = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0401',
        ]);
        SalesInvoiceItem::factory()->for($invoice)->create();

        $this->get(route('sales.invoices.print', $invoice))
            ->assertOk()
            ->assertSee('INV-2026-0401')
            ->assertSee('Print A4')
            ->assertSee('size: A4', false);
    }

    public function test_invoice_list_escapes_html_in_the_customer_name(): void
    {
        $customer = Customer::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-0501',
        ]);

        $response = $this->get(route('sales.invoices.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
