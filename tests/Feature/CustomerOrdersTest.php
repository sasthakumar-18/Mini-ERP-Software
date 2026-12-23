<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerOrdersTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_paginated_orders_newest_first_with_items(): void
    {
        $customer = Customer::factory()->create([
            'email' => 'asha@example.com',
        ]);
        $otherCustomer = Customer::factory()->create();

        $tea = Product::factory()->create([
            'code' => 'TEA-500G',
            'name' => 'Assam Tea 500g',
        ]);
        $milk = Product::factory()->create([
            'code' => 'MILK-1L',
            'name' => 'Toned Milk 1L',
        ]);

        $older = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0001',
            'created_at' => now()->subDay(),
        ]);
        SalesInvoiceItem::factory()->for($older)->for($tea)->create();

        $newer = SalesInvoice::factory()->posted()->for($customer)->create([
            'invoice_number' => 'INV-2026-0002',
            'created_at' => now(),
        ]);
        SalesInvoiceItem::factory()->for($newer)->for($milk)->create();

        SalesInvoice::factory()->posted()->for($otherCustomer)->create();

        $response = $this->getJson('/api/customers/'.urlencode($customer->email).'/orders');

        $response->assertOk()
            ->assertJsonPath('meta.per_page', 15)
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.invoice_number', 'INV-2026-0002')
            ->assertJsonPath('data.0.items.0.product_code', 'MILK-1L')
            ->assertJsonPath('data.0.customer.email', 'asha@example.com')
            ->assertJsonPath('data.1.invoice_number', 'INV-2026-0001')
            ->assertJsonPath('data.1.items.0.product_code', 'TEA-500G');
    }

    public function test_returns_404_when_customer_email_is_unknown(): void
    {
        $this->getJson('/api/customers/'.urlencode('missing@example.com').'/orders')
            ->assertNotFound();
    }
}
