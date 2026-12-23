<?php

namespace Tests\Feature;

use App\Enums\NumberSequenceType;
use App\Models\Company;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\CurrentCompany;
use App\Services\DocumentNumberService;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BelongsToCompanyTest extends TestCase
{
    use RefreshDatabase;

    public function test_queries_only_return_rows_for_the_active_company(): void
    {
        $visible = Product::factory()->create(['code' => 'TEA-500G']);

        $otherCompany = Company::factory()->create();
        $hidden = Product::withoutCompanyScope(function () use ($otherCompany): Product {
            $product = new Product([
                'code' => 'TEA-500G',
                'name' => 'Other company tea',
                'unit_price_paise' => 10000,
                'tax_percent' => 5,
                'stock_on_hand' => 4,
                'is_active' => true,
            ]);
            $product->company_id = $otherCompany->id;
            $product->save();

            return $product;
        });

        $this->assertTrue(Product::query()->whereKey($visible->id)->exists());
        $this->assertFalse(Product::query()->whereKey($hidden->id)->exists());
        $this->assertSame(1, Product::query()->count());
        $this->assertSame(2, Product::withoutCompanyScope(fn (): int => Product::query()->count()));

        $this->get(route('products.show', $hidden))->assertNotFound();
    }

    public function test_show_page_resolves_the_record_from_the_session_company_when_context_was_cleared(): void
    {
        $product = Product::factory()->create([
            'name' => 'Assam Tea 500g',
        ]);

        app(CurrentCompany::class)->clear();

        $this->get(route('products.show', $product))
            ->assertOk()
            ->assertSee('Assam Tea 500g')
            ->assertSee('Created by');
    }

    public function test_creating_sets_company_id_and_created_by_from_the_active_context(): void
    {
        $currentCompany = app(CurrentCompany::class);

        $product = Product::factory()->create();

        $this->assertSame($currentCompany->id(), $product->company_id);
        $this->assertSame($currentCompany->userId(), $product->created_by);
    }

    public function test_updating_sets_updated_by_from_the_acting_user(): void
    {
        $product = Product::factory()->create(['name' => 'Old name']);

        $product->update(['name' => 'New name']);

        $this->assertSame(app(CurrentCompany::class)->userId(), $product->fresh()->updated_by);
    }

    public function test_store_ignores_company_id_created_by_and_updated_by_from_request_input(): void
    {
        $otherCompany = Company::factory()->create();
        $otherUser = User::factory()->create();

        $response = $this->postJson(route('products.store'), [
            'code' => 'SAFE-001',
            'name' => 'Safe Product',
            'unit_price' => '10.00',
            'tax_percent' => '5',
            'opening_stock' => 0,
            'is_active' => true,
            'company_id' => $otherCompany->id,
            'created_by' => $otherUser->id,
            'updated_by' => $otherUser->id,
        ]);

        $response->assertOk();

        $product = Product::query()->where('code', 'SAFE-001')->first();

        $this->assertNotNull($product);
        $this->assertSame(app(CurrentCompany::class)->id(), $product->company_id);
        $this->assertSame(app(CurrentCompany::class)->userId(), $product->created_by);
        $this->assertNotSame($otherCompany->id, $product->company_id);
        $this->assertNotSame($otherUser->id, $product->created_by);
    }

    public function test_document_numbers_and_stock_movements_are_written_for_the_active_company_and_user(): void
    {
        $currentCompany = app(CurrentCompany::class);
        $product = Product::factory()->create(['stock_on_hand' => 5]);

        $number = DB::transaction(
            fn (): string => app(DocumentNumberService::class)->next(NumberSequenceType::SalesInvoice, 2026)
        );

        $movement = DB::transaction(
            fn (): StockMovement => app(StockService::class)->adjustment($product->id, 2, 'Count correction')
        );

        $this->assertSame('INV-2026-0001', $number);
        $this->assertDatabaseHas('number_sequences', [
            'company_id' => $currentCompany->id(),
            'type' => NumberSequenceType::SalesInvoice->value,
            'year' => 2026,
            'last_number' => 1,
        ]);
        $this->assertSame($currentCompany->id(), $movement->company_id);
        $this->assertSame($currentCompany->userId(), $movement->created_by);
    }
}
