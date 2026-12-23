<?php

namespace Tests\Feature;

use App\Enums\CompanyRole;
use App\Enums\NumberSequenceType;
use App\Models\Company;
use App\Services\CurrentCompany;
use App\Services\DocumentNumberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DocumentNumberServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_next_number_uses_locked_sequence_and_document_prefix(): void
    {
        $service = app(DocumentNumberService::class);

        $first = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));
        $second = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));
        $purchase = DB::transaction(fn () => $service->next(NumberSequenceType::PurchaseInvoice, 2026));
        $creditNote = DB::transaction(fn () => $service->next(NumberSequenceType::CreditNote, 2026));
        $debitNote = DB::transaction(fn () => $service->next(NumberSequenceType::DebitNote, 2026));

        $this->assertSame('INV-2026-0001', $first);
        $this->assertSame('INV-2026-0002', $second);
        $this->assertSame('PUR-2026-0001', $purchase);
        $this->assertSame('CN-2026-0001', $creditNote);
        $this->assertSame('DN-2026-0001', $debitNote);
    }

    public function test_document_numbers_are_sequential_per_company(): void
    {
        $service = app(DocumentNumberService::class);
        $otherCompany = Company::factory()->create();
        $this->user->companies()->attach($otherCompany->id, ['role' => CompanyRole::Admin->value]);

        $first = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));
        $second = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));

        app(CurrentCompany::class)->set($otherCompany, $this->user);

        $otherFirst = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));
        $otherSecond = DB::transaction(fn () => $service->next(NumberSequenceType::SalesInvoice, 2026));

        $this->assertSame('INV-2026-0001', $first);
        $this->assertSame('INV-2026-0002', $second);
        $this->assertSame('INV-2026-0001', $otherFirst);
        $this->assertSame('INV-2026-0002', $otherSecond);
    }
}
