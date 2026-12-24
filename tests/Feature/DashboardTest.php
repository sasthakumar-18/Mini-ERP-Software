<?php

namespace Tests\Feature;

use App\Enums\PaymentStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_header_shows_the_signed_in_user_menu(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Signed in as')
            ->assertSee($this->user->name)
            ->assertSee('Logout')
            ->assertSee('Account menu')
            ->assertDontSee('Sign out');
    }

    public function test_dashboard_shows_posted_sales_purchases_and_low_stock_count(): void
    {
        $this->travelTo('2026-12-23 10:00:00');
        config(['inventory.low_stock_threshold' => 10]);

        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-1001',
            'invoice_date' => '2026-12-23',
            'grand_total_paise' => 15000,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-1002',
            'invoice_date' => '2026-12-10',
            'grand_total_paise' => 25000,
        ]);
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-1003',
            'invoice_date' => '2026-12-23',
            'grand_total_paise' => 99000,
        ]);
        SalesInvoice::factory()->cancelled()->create([
            'invoice_number' => 'INV-2026-1004',
            'invoice_date' => '2026-12-23',
            'grand_total_paise' => 88000,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-1005',
            'invoice_date' => '2026-11-30',
            'grand_total_paise' => 77000,
        ]);
        PurchaseInvoice::factory()->posted()->create([
            'invoice_number' => 'PUR-2026-1001',
            'invoice_date' => '2026-12-05',
            'grand_total_paise' => 55500,
        ]);
        PurchaseInvoice::factory()->create([
            'invoice_number' => 'DRAFT-PUR-1002',
            'invoice_date' => '2026-12-05',
            'grand_total_paise' => 60000,
        ]);
        Product::factory()->create([
            'name' => 'Low Stock Tea',
            'stock_on_hand' => 4,
            'reorder_level' => null,
        ]);
        Product::factory()->create([
            'name' => 'Healthy Stock Tea',
            'stock_on_hand' => 40,
            'reorder_level' => null,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee("Today's sales")
            ->assertSee('₹150.00')
            ->assertSee("This month's sales")
            ->assertSee('₹400.00')
            ->assertSee("This month's purchases")
            ->assertSee('₹555.00')
            ->assertSee('Low stock')
            ->assertSee('Total receivable')
            ->assertSee('Total payable')
            ->assertSee('Overdue')
            ->assertSee('Low Stock Tea')
            ->assertSee('Create Purchase')
            ->assertSee(route('purchases.invoices.create'), false)
            ->assertDontSee('Healthy Stock Tea');
    }

    public function test_dashboard_shows_receivable_payable_and_overdue_count(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        SalesInvoice::factory()->posted()->create([
            'grand_total_paise' => 20000,
            'paid_paise' => 5000,
            'credited_paise' => 3000,
            'due_date' => '2026-12-01',
            'payment_status' => PaymentStatus::Partial,
        ]);
        SalesInvoice::factory()->posted()->create([
            'grand_total_paise' => 15000,
            'paid_paise' => 15000,
            'due_date' => '2026-12-01',
            'payment_status' => PaymentStatus::Paid,
        ]);
        PurchaseInvoice::factory()->posted()->create([
            'grand_total_paise' => 30000,
            'paid_paise' => 10000,
            'debited_paise' => 5000,
            'due_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Partial,
        ]);
        PurchaseInvoice::factory()->posted()->create([
            'grand_total_paise' => 8000,
            'paid_paise' => 0,
            'due_date' => '2026-12-30',
            'payment_status' => PaymentStatus::Unpaid,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Total receivable')
            ->assertSee('₹120.00')
            ->assertSee('Total payable')
            ->assertSee('₹230.00')
            ->assertSee('Overdue')
            ->assertSee('2');
    }

    public function test_dashboard_loads_when_a_paid_invoice_is_later_credited(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        SalesInvoice::factory()->posted()->create([
            'grand_total_paise' => 20000,
            'paid_paise' => 20000,
            'credited_paise' => 5000,
            'due_date' => '2026-12-01',
            'payment_status' => PaymentStatus::Paid,
        ]);
        SalesInvoice::factory()->posted()->create([
            'grand_total_paise' => 15000,
            'paid_paise' => 3000,
            'credited_paise' => 0,
            'due_date' => '2026-12-30',
            'payment_status' => PaymentStatus::Partial,
        ]);
        PurchaseInvoice::factory()->posted()->create([
            'grand_total_paise' => 18000,
            'paid_paise' => 18000,
            'debited_paise' => 4000,
            'due_date' => '2026-12-01',
            'payment_status' => PaymentStatus::Paid,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Total receivable')
            ->assertSee('₹120.00')
            ->assertSee('Total payable')
            ->assertSee('₹0.00')
            ->assertSee('Overdue')
            ->assertSee('0');
    }

    public function test_dashboard_lists_recent_invoices_newest_first(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-2001',
            'invoice_date' => '2026-12-20',
            'grand_total_paise' => 12000,
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-2002',
            'invoice_date' => '2026-12-22',
            'grand_total_paise' => 18000,
        ]);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSeeInOrder(['INV-2026-2002', 'INV-2026-2001'])
            ->assertSee('Asha Rao')
            ->assertSee('Recent invoices')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
    }

    public function test_sales_chart_endpoint_returns_seven_days_of_posted_totals(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        SalesInvoice::factory()->posted()->create([
            'invoice_date' => '2026-12-23',
            'grand_total_paise' => 15000,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_date' => '2026-12-21',
            'grand_total_paise' => 8000,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_date' => '2026-12-16',
            'grand_total_paise' => 50000,
        ]);
        SalesInvoice::factory()->create([
            'invoice_date' => '2026-12-23',
            'grand_total_paise' => 99000,
        ]);

        $this->getJson(route('dashboard.charts.sales'))
            ->assertOk()
            ->assertJsonPath('labels.0', 'Thu 17 Dec')
            ->assertJsonPath('labels.6', 'Wed 23 Dec')
            ->assertJsonPath('totals_paise', [0, 0, 0, 0, 8000, 0, 15000]);
    }

    public function test_top_products_chart_endpoint_returns_the_five_best_sellers_this_month(): void
    {
        $this->travelTo('2026-12-23 10:00:00');

        $products = collect([
            ['name' => 'Product A', 'quantity' => 9],
            ['name' => 'Product B', 'quantity' => 8],
            ['name' => 'Product C', 'quantity' => 7],
            ['name' => 'Product D', 'quantity' => 6],
            ['name' => 'Product E', 'quantity' => 5],
            ['name' => 'Product F', 'quantity' => 4],
        ])->map(function (array $row) {
            $product = Product::factory()->create(['name' => $row['name']]);
            $invoice = SalesInvoice::factory()->posted()->create([
                'invoice_date' => '2026-12-12',
            ]);
            SalesInvoiceItem::factory()->for($invoice)->for($product)->create([
                'product_name' => $row['name'],
                'quantity' => $row['quantity'],
                'line_total_paise' => $row['quantity'] * 1000,
            ]);

            return $product;
        });

        $oldInvoice = SalesInvoice::factory()->posted()->create([
            'invoice_date' => '2026-11-12',
        ]);
        SalesInvoiceItem::factory()->for($oldInvoice)->for($products[5])->create([
            'product_name' => 'Product F',
            'quantity' => 50,
            'line_total_paise' => 50000,
        ]);

        $draftInvoice = SalesInvoice::factory()->create([
            'invoice_date' => '2026-12-12',
        ]);
        SalesInvoiceItem::factory()->for($draftInvoice)->for($products[5])->create([
            'product_name' => 'Product F',
            'quantity' => 40,
            'line_total_paise' => 40000,
        ]);

        $this->getJson(route('dashboard.charts.top-products'))
            ->assertOk()
            ->assertJsonPath('labels', ['Product A', 'Product B', 'Product C', 'Product D', 'Product E'])
            ->assertJsonPath('quantities', [9, 8, 7, 6, 5])
            ->assertJsonMissing(['Product F']);
    }

    public function test_dashboard_escapes_html_in_customer_and_product_names(): void
    {
        config(['inventory.low_stock_threshold' => 10]);

        $customer = Customer::factory()->create([
            'name' => "O'Reilly <script>alert('xss')</script>",
        ]);
        SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-3001',
        ]);
        Product::factory()->create([
            'name' => '<img src=x onerror=alert(1)>',
            'code' => 'XSS-1',
            'stock_on_hand' => 1,
            'reorder_level' => null,
        ]);

        $content = $this->get(route('dashboard'))
            ->assertOk()
            ->getContent();

        $this->assertStringContainsString('&lt;script&gt;', $content);
        $this->assertStringNotContainsString("<script>alert('xss')</script>", $content);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $content);
        $this->assertStringNotContainsString('<img src=x onerror=alert(1)>', $content);
    }
}
