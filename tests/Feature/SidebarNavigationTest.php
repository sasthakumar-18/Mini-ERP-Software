<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SidebarNavigationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_dashboard_groups_modules_under_accordion_parents(): void
    {
        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('data-sidebar-nav', false)
            ->assertSeeInOrder([
                'Dashboard',
                'Sales',
                'Customers',
                'Sales Invoice',
                'Sales Receipts',
                'Credit Notes',
                'Purchase',
                'Purchase Invoice',
                'Vendors',
                'Debit Notes',
                'Purchase Receipts',
                'Products',
                'Inventory',
                'Administration',
                'Users',
                'Companies',
                'Reports',
            ]);
    }

    public function test_sales_invoice_page_opens_the_sales_group_and_marks_the_invoice_link_current(): void
    {
        $response = $this->get(route('sales.invoices.index'));

        $response->assertOk();
        $response->assertSee('aria-controls="sidebar-group-sales"', false);
        $response->assertSee('id="sidebar-group-sales"', false);
        $this->assertMatchesRegularExpression(
            '/aria-controls="sidebar-group-sales"[^>]*aria-expanded="true"/',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/href="'.preg_quote(route('sales.invoices.index'), '/').'"[^>]*aria-current="page"/',
            $response->getContent(),
        );
    }

    public function test_debit_note_page_opens_the_purchase_group(): void
    {
        $response = $this->get(route('purchases.debit-notes.index'));

        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/aria-controls="sidebar-group-purchase"[^>]*aria-expanded="true"/',
            $response->getContent(),
        );
        $this->assertMatchesRegularExpression(
            '/href="'.preg_quote(route('purchases.debit-notes.index'), '/').'"[^>]*aria-current="page"/',
            $response->getContent(),
        );
    }

    public function test_cashier_sidebar_hides_restricted_modules(): void
    {
        $this->actingAsRole(CompanyRole::Cashier);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Dashboard')
            ->assertSee('Customers')
            ->assertSee('Sales Invoice')
            ->assertSee('Inventory')
            ->assertDontSee('Sales Receipts')
            ->assertDontSee('Credit Notes')
            ->assertDontSee('Purchase Invoice')
            ->assertDontSee('Vendors')
            ->assertDontSee('Debit Notes')
            ->assertDontSee('Purchase Receipts')
            ->assertDontSee('Administration')
            ->assertDontSee('Reports');
    }

    public function test_manager_sidebar_hides_administration(): void
    {
        $this->actingAsRole(CompanyRole::Manager);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Purchase Invoice')
            ->assertSee('Reports')
            ->assertDontSee('Administration')
            ->assertDontSee('>Users</', false)
            ->assertDontSee('>Companies</', false);
    }
}
