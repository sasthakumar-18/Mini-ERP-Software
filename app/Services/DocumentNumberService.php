<?php

namespace App\Services;

use App\Enums\NumberSequenceType;
use App\Models\NumberSequence;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DocumentNumberService
{
    public function __construct(private CurrentCompany $currentCompany) {}

    public function next(NumberSequenceType $type, ?int $year = null): string
    {
        $this->assertRunningInTransaction();

        $companyId = $this->currentCompany->requireId();
        $year ??= (int) now()->year;

        $this->ensureSequenceExists($companyId, $type, $year);

        // Lock this company/type/year row so concurrent inserts cannot read the same last_number.
        // The lock stays held until the caller's transaction commits with the document.
        $sequence = NumberSequence::query()
            ->where('company_id', $companyId)
            ->where('type', $type)
            ->where('year', $year)
            ->lockForUpdate()
            ->firstOrFail();

        $sequence->last_number++;
        $sequence->save();

        return sprintf(
            '%s-%d-%04d',
            $this->prefix($type),
            $year,
            $sequence->last_number,
        );
    }

    private function ensureSequenceExists(int $companyId, NumberSequenceType $type, int $year): void
    {
        $exists = NumberSequence::query()
            ->where('company_id', $companyId)
            ->where('type', $type)
            ->where('year', $year)
            ->exists();

        if ($exists) {
            return;
        }

        try {
            NumberSequence::query()->create([
                'type' => $type,
                'year' => $year,
                'last_number' => 0,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Another transaction inserted the same company/type/year row first.
        }
    }

    private function prefix(NumberSequenceType $type): string
    {
        return match ($type) {
            NumberSequenceType::SalesInvoice => 'INV',
            NumberSequenceType::PurchaseInvoice => 'PUR',
            NumberSequenceType::CreditNote => 'CN',
            NumberSequenceType::DebitNote => 'DN',
            NumberSequenceType::SalesReceipt => 'RCT',
            NumberSequenceType::PurchaseReceipt => 'PAY',
        };
    }

    private function assertRunningInTransaction(): void
    {
        if (DB::transactionLevel() === 0) {
            throw new RuntimeException('DocumentNumberService must run inside the caller\'s database transaction.');
        }
    }
}
