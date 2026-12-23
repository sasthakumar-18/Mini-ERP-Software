<?php

namespace Tests\Feature;

use App\Enums\DocumentStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockMovementType;
use App\Jobs\SendOrderConfirmation;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\StockMovement;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class StoreOrderTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_order_creates_posted_invoice_payment_and_deducts_stock(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'asha@example.com',
            'customer_name' => 'Asha Rao',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => 25000,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.grand_total_paise', 20000)
            ->assertJsonPath('data.amount_received_paise', 25000)
            ->assertJsonPath('data.balance_returned_paise', 5000)
            ->assertJsonPath('data.change_denominations.notes.0.denomination_rupees', 50)
            ->assertJsonPath('data.change_denominations.notes.0.count', 1)
            ->assertJsonPath('data.payment_status', PaymentStatus::Paid->value)
            ->assertJsonPath('data.items.0.product_code', 'TEA-500G')
            ->assertJsonPath('data.items.0.quantity', 2);

        $this->assertDatabaseHas('customers', [
            'email' => 'asha@example.com',
            'name' => 'Asha Rao',
        ]);
        $this->assertDatabaseHas('sales_invoices', [
            'status' => DocumentStatus::Posted->value,
            'grand_total_paise' => 20000,
            'balance_returned_paise' => 5000,
        ]);
        $this->assertDatabaseHas('payments', [
            'amount_paise' => 20000,
        ]);
        $this->assertSame(8, $product->fresh()->stock_on_hand);
        $this->assertSame(StockMovementType::Sale, StockMovement::query()->first()->type);
        Queue::assertPushed(SendOrderConfirmation::class);
    }

    public function test_duplicate_product_lines_are_merged_on_the_invoice(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 5000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'merge@example.com',
            'customer_name' => 'Merge Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => 15000,
        ]);

        $response->assertCreated()
            ->assertJsonCount(1, 'data.items')
            ->assertJsonPath('data.items.0.quantity', 3);

        $this->assertSame(7, $product->fresh()->stock_on_hand);
        $this->assertSame(1, SalesInvoice::query()->first()->items()->count());
    }

    public function test_existing_customer_is_reused_by_email(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $customer = Customer::factory()->create([
            'email' => 'reuse@example.com',
            'name' => 'Original Name',
        ]);
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'reuse@example.com',
            'customer_name' => 'New Name',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 10000,
        ])->assertCreated()
            ->assertJsonPath('data.customer.id', $customer->id)
            ->assertJsonPath('data.customer.name', 'Original Name');

        $this->assertSame(1, Customer::query()->where('email', 'reuse@example.com')->count());
    }

    public function test_insufficient_stock_returns_422_with_product_and_available_quantity(): void
    {
        $product = Product::factory()->create([
            'name' => 'Toned Milk 1L',
            'stock_on_hand' => 2,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'stock@example.com',
            'customer_name' => 'Stock Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
            'amount_received' => 100000,
        ]);

        $response->assertUnprocessable()
            ->assertJsonPath('product_name', 'Toned Milk 1L')
            ->assertJsonPath('available_quantity', 2)
            ->assertJsonPath('requested_quantity', 5)
            ->assertJsonPath('message', 'Insufficient stock for Toned Milk 1L. Available quantity: 2.');

        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertSame(0, SalesInvoice::query()->count());
    }

    public function test_amount_received_below_grand_total_returns_422(): void
    {
        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'pay@example.com',
            'customer_name' => 'Pay Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 9999,
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Amount received is below the grand total.')
            ->assertJsonPath('grand_total_paise', 10000);

        $this->assertSame(5, $product->fresh()->stock_on_hand);
        $this->assertSame(0, SalesInvoice::query()->count());
    }

    public function test_repeated_idempotency_key_returns_the_same_invoice(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $payload = [
            'customer_email' => 'idem@example.com',
            'customer_name' => 'Idem Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 10000,
        ];

        $first = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'order-key-1',
        ]);
        $second = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'order-key-1',
        ]);

        $first->assertCreated();
        $second->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'))
            ->assertJsonPath('data.invoice_number', $first->json('data.invoice_number'));

        $this->assertSame(1, SalesInvoice::query()->count());
        $this->assertSame(9, $product->fresh()->stock_on_hand);
        Queue::assertPushed(SendOrderConfirmation::class, 1);
    }

    public function test_missing_required_fields_return_422(): void
    {
        $this->postJson('/api/orders', [])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['customer_email', 'customer_name', 'items', 'amount_received']);
    }

    public function test_successful_order_returns_correct_subtotal_tax_round_off_and_grand_total(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 1999,
            'tax_percent' => 18,
            'stock_on_hand' => 5,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'totals@example.com',
            'customer_name' => 'Totals Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 2400,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.subtotal_paise', 1999)
            ->assertJsonPath('data.tax_paise', 360)
            ->assertJsonPath('data.round_off_paise', 41)
            ->assertJsonPath('data.grand_total_paise', 2400)
            ->assertJsonPath('data.items.0.line_subtotal_paise', 1999)
            ->assertJsonPath('data.items.0.line_tax_paise', 360)
            ->assertJsonPath('data.items.0.line_total_paise', 2359);

        $this->assertDatabaseHas('sales_invoices', [
            'subtotal_paise' => 1999,
            'tax_paise' => 360,
            'round_off_paise' => 41,
            'grand_total_paise' => 2400,
        ]);
    }

    public function test_successful_order_deducts_stock_and_writes_sale_movement(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'stock_on_hand' => 10,
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'stock-move@example.com',
            'customer_name' => 'Stock Mover',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 3],
            ],
            'amount_received' => 30000,
        ]);

        $response->assertCreated();

        $invoice = SalesInvoice::query()->first();

        $this->assertSame(7, $product->fresh()->stock_on_hand);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseHas('stock_movements', [
            'product_id' => $product->id,
            'type' => StockMovementType::Sale->value,
            'quantity_change' => -3,
            'stock_after' => 7,
            'reference_type' => $invoice->getMorphClass(),
            'reference_id' => $invoice->id,
        ]);
    }

    public function test_insufficient_stock_returns_422_without_writing_a_stock_movement(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'name' => 'Toned Milk 1L',
            'stock_on_hand' => 2,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'nostock@example.com',
            'customer_name' => 'No Stock Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 5],
            ],
            'amount_received' => 100000,
        ])->assertUnprocessable()
            ->assertJsonPath('available_quantity', 2);

        $this->assertSame(2, $product->fresh()->stock_on_hand);
        $this->assertDatabaseCount('stock_movements', 0);
        $this->assertDatabaseCount('sales_invoices', 0);
        Queue::assertNotPushed(SendOrderConfirmation::class);
    }

    public function test_repeated_idempotency_key_does_not_deduct_stock_twice(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 10,
        ]);

        $payload = [
            'customer_email' => 'idem-stock@example.com',
            'customer_name' => 'Idem Stock Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2],
            ],
            'amount_received' => 20000,
        ];

        $first = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'order-key-stock',
        ]);
        $second = $this->postJson('/api/orders', $payload, [
            'Idempotency-Key' => 'order-key-stock',
        ]);

        $first->assertCreated();
        $second->assertOk()
            ->assertJsonPath('data.id', $first->json('data.id'));

        $this->assertSame(8, $product->fresh()->stock_on_hand);
        $this->assertDatabaseCount('stock_movements', 1);
        $this->assertDatabaseCount('sales_invoices', 1);
        Queue::assertPushed(SendOrderConfirmation::class, 1);
    }

    public function test_successful_order_dispatches_send_order_confirmation_job(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 4,
        ]);

        $response = $this->postJson('/api/orders', [
            'customer_email' => 'job-dispatch@example.com',
            'customer_name' => 'Job Dispatch Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'amount_received' => 10000,
        ]);

        $response->assertCreated();

        Queue::assertPushed(SendOrderConfirmation::class, function (SendOrderConfirmation $job) use ($response): bool {
            return $job->invoice->id === $response->json('data.id');
        });
    }

    public function test_manager_order_uses_an_overridden_rate(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 4,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'rate@example.com',
            'customer_name' => 'Rate Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 2, 'unit_price_paise' => 7500],
            ],
            'amount_received' => 15000,
        ])->assertCreated()
            ->assertJsonPath('data.grand_total_paise', 15000)
            ->assertJsonPath('data.items.0.unit_price_paise', 7500);
    }

    public function test_unpaid_order_posts_the_invoice_without_a_payment(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 5,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'unpaid@example.com',
            'customer_name' => 'Unpaid Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'payment_status' => PaymentStatus::Unpaid->value,
        ])->assertCreated()
            ->assertJsonPath('data.payment_status', PaymentStatus::Unpaid->value)
            ->assertJsonPath('data.amount_received_paise', 0)
            ->assertJsonPath('data.balance_returned_paise', 0)
            ->assertJsonCount(0, 'data.payments');

        $this->assertSame(4, $product->fresh()->stock_on_hand);
        $this->assertSame(0, SalesInvoice::query()->firstOrFail()->payments()->count());
        Queue::assertPushed(SendOrderConfirmation::class);
    }

    public function test_paid_order_records_the_selected_payment_method(): void
    {
        Queue::fake([SendOrderConfirmation::class]);

        $product = Product::factory()->create([
            'unit_price_paise' => 10000,
            'tax_percent' => 0,
            'stock_on_hand' => 3,
        ]);

        $this->postJson('/api/orders', [
            'customer_email' => 'upi@example.com',
            'customer_name' => 'Upi Buyer',
            'items' => [
                ['product_id' => $product->id, 'quantity' => 1],
            ],
            'payment_status' => PaymentStatus::Paid->value,
            'payment_method' => PaymentMethod::Upi->value,
            'amount_received' => 10000,
        ])->assertCreated()
            ->assertJsonPath('data.payment_status', PaymentStatus::Paid->value)
            ->assertJsonPath('data.payments.0.method', PaymentMethod::Upi->value);
    }
}
