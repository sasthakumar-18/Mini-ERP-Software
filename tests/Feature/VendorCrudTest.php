<?php

namespace Tests\Feature;

use App\Models\PurchaseInvoice;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VendorCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_vendor_list_searches_by_gstin(): void
    {
        Vendor::factory()->create([
            'name' => 'Nilgiri Supplies',
            'gstin' => '33AAAAA0000A1Z5',
        ]);
        Vendor::factory()->create([
            'name' => 'Other Vendor',
            'gstin' => '29BBBBB1111B1Z6',
        ]);

        $this->get(route('vendors.index', ['q' => '33AAAAA0000A1Z5']))
            ->assertOk()
            ->assertSee('Nilgiri Supplies')
            ->assertDontSee('Other Vendor');
    }

    public function test_valid_vendor_is_created(): void
    {
        $this->post(route('vendors.store'), [
            'name' => 'Nilgiri Supplies',
            'email' => 'nilgiri@example.com',
            'phone' => '9876543210',
            'gstin' => '33AAAAA0000A1Z5',
            'address' => '12 Market Road',
        ])->assertRedirect();

        $this->assertDatabaseHas('vendors', [
            'email' => 'nilgiri@example.com',
            'name' => 'Nilgiri Supplies',
            'gstin' => '33AAAAA0000A1Z5',
        ]);
    }

    public function test_store_returns_422_when_the_vendor_name_is_missing(): void
    {
        $this->postJson(route('vendors.store'), [
            'email' => 'nilgiri@example.com',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['name']);
    }

    public function test_vendor_update_changes_the_name(): void
    {
        $vendor = Vendor::factory()->create([
            'name' => 'Nilgiri Supplies',
            'email' => 'nilgiri@example.com',
        ]);

        $this->put(route('vendors.update', $vendor), [
            'name' => 'Nilgiri Traders',
            'email' => 'nilgiri@example.com',
        ])->assertRedirect(route('vendors.show', $vendor));

        $this->assertSame('Nilgiri Traders', $vendor->fresh()->name);
    }

    public function test_vendor_view_shows_purchase_history_newest_first(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Supplies']);
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0001',
            'invoice_date' => '2026-12-01',
        ]);
        PurchaseInvoice::factory()->for($vendor)->create([
            'invoice_number' => 'PUR-2026-0002',
            'invoice_date' => '2026-12-20',
        ]);

        $response = $this->get(route('vendors.show', $vendor));

        $response->assertOk()
            ->assertSee('Purchase history')
            ->assertSee('Outstanding')
            ->assertSee('Advance')
            ->assertSee('Statement')
            ->assertSee('PUR-2026-0001')
            ->assertSee('PUR-2026-0002')
            ->assertSee('Created by')
            ->assertSee('Updated by')
            ->assertSee($this->user->name);
        $this->assertLessThan(
            strpos($response->getContent(), 'PUR-2026-0001'),
            strpos($response->getContent(), 'PUR-2026-0002'),
        );
    }

    public function test_vendor_can_be_soft_deleted(): void
    {
        $vendor = Vendor::factory()->create(['name' => 'Nilgiri Supplies']);

        $this->delete(route('vendors.destroy', $vendor))
            ->assertRedirect(route('vendors.index'));

        $this->assertSoftDeleted($vendor);
    }

    public function test_vendor_list_escapes_html_in_the_vendor_name(): void
    {
        Vendor::factory()->create([
            'name' => '<script>alert("xss")</script>',
        ]);

        $response = $this->get(route('vendors.index'));

        $response->assertOk();
        $response->assertSee('&lt;script&gt;alert(&quot;xss&quot;)&lt;/script&gt;', false);
        $response->assertDontSee('<script>alert("xss")</script>', false);
    }
}
