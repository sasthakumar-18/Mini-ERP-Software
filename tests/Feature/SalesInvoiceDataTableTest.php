<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\PaymentStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesInvoiceDataTableTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-23 10:00:00');
    }

    public function test_invoice_list_renders_the_data_table_columns_and_status_pills(): void
    {
        $customer = Customer::factory()->create(['name' => 'Asha Rao']);

        SalesInvoice::factory()->for($customer)->posted()->create([
            'invoice_number' => 'INV-2026-0801',
            'invoice_date' => '2026-12-10',
            'payment_status' => PaymentStatus::Unpaid,
            'amount_received_paise' => 0,
        ]);
        SalesInvoice::factory()->for($customer)->cancelled()->create([
            'invoice_number' => 'INV-2026-0802',
            'invoice_date' => '2026-12-11',
        ]);

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('S.NO')
            ->assertSee('Party name')
            ->assertSee('INV-2026-0801')
            ->assertSee(route('sales.invoices.show', SalesInvoice::query()->where('invoice_number', 'INV-2026-0801')->first()), false)
            ->assertSee('Asha Rao')
            ->assertSee('Unpaid')
            ->assertSee('bg-red-50', false)
            ->assertSee('Cancelled')
            ->assertSee('bg-slate-100', false)
            ->assertSee('Showing 2 of 2 entries')
            ->assertSee('Export selected');
    }

    public function test_invoice_list_sorts_by_a_whitelisted_column(): void
    {
        $asha = Customer::factory()->create(['name' => 'Asha Rao']);
        $zara = Customer::factory()->create(['name' => 'Zara Khan']);

        SalesInvoice::factory()->for($zara)->create([
            'invoice_number' => 'INV-2026-0811',
            'invoice_date' => '2026-12-10',
        ]);
        SalesInvoice::factory()->for($asha)->create([
            'invoice_number' => 'INV-2026-0812',
            'invoice_date' => '2026-12-10',
        ]);

        $this->get(route('sales.invoices.index', [
            'sort' => 'customer_name',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertSeeInOrder(['Asha Rao', 'Zara Khan']);
    }

    public function test_invoice_list_rejects_a_sort_column_that_is_not_whitelisted(): void
    {
        $this->get(route('sales.invoices.index', [
            'sort' => 'notes',
            'direction' => 'asc',
        ]))
            ->assertSessionHasErrors('sort');
    }

    public function test_invoice_list_rejects_an_invalid_sort_direction(): void
    {
        $this->get(route('sales.invoices.index', [
            'sort' => 'invoice_date',
            'direction' => 'sideways',
        ]))
            ->assertSessionHasErrors('direction');
    }

    public function test_invoice_list_rejects_a_page_size_that_is_not_allowed(): void
    {
        $this->get(route('sales.invoices.index', [
            'per_page' => 15,
        ]))
            ->assertSessionHasErrors('per_page');
    }

    public function test_invoice_list_pagination_links_keep_the_current_sort(): void
    {
        SalesInvoice::factory()->count(11)->sequence(fn ($sequence) => [
            'invoice_number' => sprintf('INV-2026-%04d', $sequence->index + 850),
            'invoice_date' => '2026-12-10',
        ])->create();

        $this->get(route('sales.invoices.index', [
            'per_page' => 10,
            'sort' => 'invoice_number',
            'direction' => 'asc',
        ]))
            ->assertOk()
            ->assertSee('sort=invoice_number', false)
            ->assertSee('direction=asc', false)
            ->assertSee('per_page=10', false);
    }

    public function test_invoice_list_serial_numbers_continue_on_the_second_page(): void
    {
        SalesInvoice::factory()->count(11)->sequence(fn ($sequence) => [
            'invoice_number' => sprintf('INV-2026-%04d', $sequence->index + 820),
            'invoice_date' => '2026-12-10',
        ])->create();

        $this->get(route('sales.invoices.index', [
            'per_page' => 10,
            'page' => 2,
        ]))
            ->assertOk()
            ->assertSee('Showing 1 of 11 entries')
            ->assertSee('>11<', false);
    }

    public function test_invoice_list_totals_cover_every_page_and_exclude_cancelled_invoices(): void
    {
        SalesInvoice::factory()->count(11)->posted()->sequence(fn ($sequence) => [
            'invoice_number' => sprintf('INV-2026-%04d', $sequence->index + 830),
            'invoice_date' => '2026-12-10',
            'subtotal_paise' => 10000,
            'grand_total_paise' => 11800,
        ])->create();
        SalesInvoice::factory()->cancelled()->create([
            'invoice_number' => 'INV-2026-0899',
            'invoice_date' => '2026-12-09',
            'subtotal_paise' => 50000,
            'grand_total_paise' => 59000,
        ]);

        $response = $this->get(route('sales.invoices.index', ['per_page' => 10]));

        $response->assertOk()
            ->assertSee('Showing 10 of 12 entries')
            ->assertSee('Subtotal')
            ->assertSee('₹1,100.00')
            ->assertSee('₹1,298.00')
            ->assertDontSee('₹1,888.00');
    }

    public function test_invoice_list_empty_state_offers_to_clear_filters(): void
    {
        $this->get(route('sales.invoices.index', ['q' => 'INV-MISSING']))
            ->assertOk()
            ->assertSee('No invoices found')
            ->assertSee('Clear filters');
    }

    public function test_invoice_list_export_selected_includes_only_the_chosen_company_rows(): void
    {
        $kept = SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0841',
            'invoice_date' => '2026-12-12',
            'grand_total_paise' => 11800,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0842',
            'invoice_date' => '2026-12-13',
            'grand_total_paise' => 22000,
        ]);

        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        $foreignInvoice = SalesInvoice::withoutCompanyScope(function () use ($otherCompany, $otherUser): SalesInvoice {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return SalesInvoice::factory()->posted()->create([
                'invoice_number' => 'INV-OTHER-0843',
                'invoice_date' => '2026-12-12',
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $response = $this->get(route('sales.invoices.export', [
            'ids' => [$kept->id, $foreignInvoice->id],
        ]));

        $response->assertOk();
        $response->assertDownload('sales-invoices.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('INV-2026-0841', $csv);
        $this->assertStringNotContainsString('INV-2026-0842', $csv);
        $this->assertStringNotContainsString('INV-OTHER-0843', $csv);
    }
}
