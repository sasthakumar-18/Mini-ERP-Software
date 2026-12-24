<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesInvoice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CustomerCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_list_searches_by_email(): void
    {
        Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);
        Customer::factory()->create([
            'name' => 'Other Person',
            'email' => 'other@example.com',
        ]);

        $this->get(route('customers.index', ['q' => 'asha@example.com']))
            ->assertOk()
            ->assertSee('Asha Rao')
            ->assertDontSee('Other Person');
    }

    public function test_valid_customer_is_created(): void
    {
        $this->post(route('customers.store'), [
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
            'phone' => '9876543210',
            'address' => '12 Market Road',
        ])->assertRedirect();

        $this->assertDatabaseHas('customers', [
            'email' => 'asha@example.com',
            'name' => 'Asha Rao',
            'phone' => '9876543210',
        ]);
    }

    public function test_duplicate_customer_email_is_rejected_in_the_same_company(): void
    {
        Customer::factory()->create(['email' => 'asha@example.com']);

        $this->postJson(route('customers.store'), [
            'name' => 'Duplicate Customer',
            'email' => 'asha@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors([
                'email' => 'The email has already been taken.',
            ]);
    }

    public function test_store_returns_422_when_the_customer_email_is_missing(): void
    {
        $this->postJson(route('customers.store'), [
            'name' => 'Asha Rao',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);
    }

    public function test_customer_update_changes_the_name(): void
    {
        $customer = Customer::factory()->create([
            'name' => 'Asha Rao',
            'email' => 'asha@example.com',
        ]);

        $this->put(route('customers.update', $customer), [
            'name' => 'Asha R.',
            'email' => 'asha@example.com',
        ])->assertRedirect(route('customers.show', $customer));

        $this->assertSame('Asha R.', $customer->fresh()->name);
    }

    public function test_customer_view_shows_order_history_newest_first(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-0001',
            'invoice_date' => '2026-12-01',
        ]);
        SalesInvoice::factory()->for($customer)->create([
            'invoice_number' => 'INV-2026-0002',
            'invoice_date' => '2026-12-20',
        ]);

        $response = $this->get(route('customers.show', $customer));

        $response->assertOk()
            ->assertSee('Order history')
            ->assertSee('Outstanding')
            ->assertSee('Advance')
            ->assertSee('Statement')
            ->assertSee('INV-2026-0001')
            ->assertSee('INV-2026-0002')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
        $this->assertLessThan(
            strpos($response->getContent(), 'INV-2026-0001'),
            strpos($response->getContent(), 'INV-2026-0002'),
        );
    }

    public function test_customer_can_be_soft_deleted(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);

        $this->delete(route('customers.destroy', $customer))
            ->assertRedirect(route('customers.index'));

        $this->assertSoftDeleted($customer);
    }

    public function test_customer_list_escapes_html_in_the_customer_name(): void
    {
        Customer::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);

        $response = $this->get(route('customers.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
