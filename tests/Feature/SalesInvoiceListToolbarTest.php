<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Models\Company;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\User;
use App\Services\CurrentCompany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SalesInvoiceListToolbarTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-12-23 10:00:00');
    }

    public function test_invoice_list_defaults_to_this_month_and_renders_the_toolbar(): void
    {
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0701',
            'invoice_date' => '2026-12-10',
        ]);
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0702',
            'invoice_date' => '2026-11-10',
        ]);

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('Sales invoices')
            ->assertSee('This Month')
            ->assertSee('01/12/2026 - 31/12/2026')
            ->assertSee('Export CSV')
            ->assertSee('Filter')
            ->assertSee('INV-2026-0701')
            ->assertDontSee('INV-2026-0702');
    }

    public function test_invoice_list_filters_by_customer_and_amount_range(): void
    {
        $asha = Customer::factory()->create(['name' => 'Asha Rao']);
        $rahul = Customer::factory()->create(['name' => 'Rahul Menon']);

        SalesInvoice::factory()->for($asha)->create([
            'invoice_number' => 'INV-2026-0711',
            'invoice_date' => '2026-12-08',
            'grand_total_paise' => 15000,
            'status' => DocumentStatus::Posted,
            'payment_status' => PaymentStatus::Paid,
        ]);
        SalesInvoice::factory()->for($rahul)->create([
            'invoice_number' => 'INV-2026-0712',
            'invoice_date' => '2026-12-09',
            'grand_total_paise' => 45000,
        ]);

        $this->get(route('sales.invoices.index', [
            'customer_id' => $asha->id,
            'min_amount' => '100.00',
            'max_amount' => '200.00',
        ]))
            ->assertOk()
            ->assertSee('INV-2026-0711')
            ->assertDontSee('INV-2026-0712');
    }

    public function test_invoice_list_ajax_returns_only_the_results_fragment(): void
    {
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0721',
            'invoice_date' => '2026-12-11',
        ]);

        $this->withHeaders([
            'X-Requested-With' => 'XMLHttpRequest',
            'X-List-Partial' => '1',
        ])->get(route('sales.invoices.index', ['q' => 'INV-2026-0721']))
            ->assertOk()
            ->assertSee('INV-2026-0721')
            ->assertSee('data-list-results', false)
            ->assertDontSee('Logout')
            ->assertDontSee('data-list-toolbar', false);
    }

    public function test_invoice_list_csv_export_includes_filtered_rows(): void
    {
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0731',
            'invoice_date' => '2026-12-12',
            'grand_total_paise' => 11800,
        ]);
        SalesInvoice::factory()->posted()->create([
            'invoice_number' => 'INV-2026-0732',
            'invoice_date' => '2026-11-12',
            'grand_total_paise' => 22000,
        ]);

        $response = $this->get(route('sales.invoices.export'));

        $response->assertOk();
        $response->assertDownload('sales-invoices.csv');

        $csv = $response->streamedContent();

        $this->assertStringContainsString('INV-2026-0731', $csv);
        $this->assertStringNotContainsString('INV-2026-0732', $csv);
        $this->assertStringContainsString('118.00', $csv);
        $this->assertStringContainsString('Totals', $csv);
    }

    public function test_invoice_list_rejects_an_invalid_amount_range(): void
    {
        $this->get(route('sales.invoices.index', [
            'min_amount' => '200.00',
            'max_amount' => '50.00',
        ]))
            ->assertSessionHasErrors('max_amount');
    }

    public function test_invoice_list_previous_month_preset_hides_current_month_invoices(): void
    {
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0751',
            'invoice_date' => '2026-12-10',
        ]);
        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0752',
            'invoice_date' => '2026-11-10',
        ]);

        $this->get(route('sales.invoices.index', ['range' => 'previous_month']))
            ->assertOk()
            ->assertSee('Previous Month')
            ->assertSee('01/11/2026 - 30/11/2026')
            ->assertSee('INV-2026-0752')
            ->assertDontSee('INV-2026-0751');
    }

    public function test_invoice_list_rejects_a_customer_from_another_company(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();
        $otherCompany->users()->attach($otherUser->id, ['role' => CompanyRole::Admin->value]);
        $foreignCustomer = Customer::withoutCompanyScope(function () use ($otherCompany, $otherUser): Customer {
            app(CurrentCompany::class)->set($otherCompany, $otherUser);

            return Customer::factory()->create([
                'name' => 'Other Co Customer',
            ]);
        });

        app(CurrentCompany::class)->set($this->company, $this->user);

        $this->get(route('sales.invoices.index', [
            'customer_id' => $foreignCustomer->id,
        ]))
            ->assertSessionHasErrors('customer_id');
    }

    public function test_cashier_can_open_the_invoice_list_toolbar(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        SalesInvoice::factory()->create([
            'invoice_number' => 'INV-2026-0741',
            'invoice_date' => '2026-12-13',
        ]);

        $this->get(route('sales.invoices.index'))
            ->assertOk()
            ->assertSee('INV-2026-0741')
            ->assertSee('Export CSV');
    }
}
