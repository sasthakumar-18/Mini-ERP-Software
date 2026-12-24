<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CreditNoteService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private StockService $stock,
        private DocumentNumberService $numbers,
        private InvoiceBalanceService $balances,
    ) {}

    /**
     * @return array<int, int>
     */
    public function remainingQuantities(SalesInvoice $invoice, ?int $ignoreCreditNoteId = null): array
    {
        $invoice->loadMissing('items');

        $credited = CreditNoteItem::query()
            ->selectRaw('sales_invoice_item_id, SUM(quantity) as credited_quantity')
            ->whereIn('sales_invoice_item_id', $invoice->items->pluck('id'))
            ->whereHas('creditNote', function ($query) use ($ignoreCreditNoteId): void {
                $query->where('status', DocumentStatus::Posted)
                    ->when($ignoreCreditNoteId !== null, fn ($query) => $query->whereKeyNot($ignoreCreditNoteId));
            })
            ->groupBy('sales_invoice_item_id')
            ->pluck('credited_quantity', 'sales_invoice_item_id');

        return $invoice->items
            ->mapWithKeys(fn (SalesInvoiceItem $item): array => [
                $item->id => max(0, $item->quantity - (int) ($credited[$item->id] ?? 0)),
            ])
            ->all();
    }

    /**
     * @param  array{
     *     sales_invoice_id: int,
     *     note_date: string,
     *     reason: string,
     *     items: list<array{sales_invoice_item_id: int, quantity: int}>
     * }  $payload
     */
    public function createDraft(array $payload): CreditNote
    {
        return DB::transaction(function () use ($payload): CreditNote {
            $invoice = SalesInvoice::query()
                ->whereKey($payload['sales_invoice_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $invoice->load('items');
            $this->assertInvoiceCanReceiveReturns($invoice);
            $this->assertReturnQuantities($invoice, $payload['items']);

            $totals = $this->calculate($invoice, $payload['items']);

            $note = CreditNote::query()->create([
                'note_number' => 'DRAFT-'.Str::uuid(),
                'sales_invoice_id' => $invoice->id,
                'customer_id' => $invoice->customer_id,
                'status' => DocumentStatus::Draft,
                'note_date' => $payload['note_date'],
                'reason' => $payload['reason'],
                'subtotal_paise' => $totals['subtotal_paise'],
                'tax_paise' => $totals['tax_paise'],
                'round_off_paise' => $totals['round_off_paise'],
                'total_paise' => $totals['total_paise'],
            ]);

            $note->update([
                'note_number' => 'DRAFT-'.$note->id,
            ]);
            $note->items()->createMany($totals['lines']);

            return $note->refresh()->load(['customer', 'salesInvoice', 'items.salesInvoiceItem']);
        });
    }

    public function post(CreditNote $note): CreditNote
    {
        return DB::transaction(function () use ($note): CreditNote {
            $locked = CreditNote::query()
                ->whereKey($note->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::Draft) {
                throw new InvalidInvoiceStateException('Only draft credit notes can be posted.');
            }

            $locked->load('items');

            if ($locked->items->isEmpty()) {
                throw new InvalidInvoiceStateException('Add at least one item before posting.');
            }

            $invoice = SalesInvoice::query()
                ->whereKey($locked->sales_invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice->load('items');
            $this->assertInvoiceCanReceiveReturns($invoice);
            $this->assertReturnQuantities(
                $invoice,
                $locked->items->map(fn ($item): array => [
                    'sales_invoice_item_id' => $item->sales_invoice_item_id,
                    'quantity' => $item->quantity,
                ])->all(),
                $locked->id,
            );

            $locked->update([
                'note_number' => $this->numbers->next(NumberSequenceType::CreditNote),
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
            ]);

            $this->stock->creditNote(
                $locked->items->map(fn ($item): array => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ])->all(),
                $locked,
            );

            $this->balances->refreshSalesInvoice($invoice);

            return $locked->refresh()->load(['customer', 'salesInvoice', 'items.salesInvoiceItem']);
        });
    }

    public function cancel(CreditNote $note, string $reason): CreditNote
    {
        return DB::transaction(function () use ($note, $reason): CreditNote {
            $locked = CreditNote::query()
                ->whereKey($note->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new InvalidInvoiceStateException('This credit note is already cancelled.');
            }

            if ($locked->status === DocumentStatus::Posted) {
                $invoice = SalesInvoice::query()
                    ->whereKey($locked->sales_invoice_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->stock->reversal($locked, $reason);

                $locked->update([
                    'status' => DocumentStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                ]);

                $this->balances->refreshSalesInvoice($invoice);

                return $locked->refresh()->load(['customer', 'salesInvoice', 'items.salesInvoiceItem']);
            }

            $locked->update([
                'status' => DocumentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $locked->refresh()->load(['customer', 'salesInvoice', 'items.salesInvoiceItem']);
        });
    }

    private function assertInvoiceCanReceiveReturns(SalesInvoice $invoice): void
    {
        if ($invoice->status !== DocumentStatus::Posted) {
            throw ValidationException::withMessages([
                'sales_invoice_id' => 'Credit notes can only be created against a posted sales invoice.',
            ]);
        }
    }

    /**
     * @param  list<array{sales_invoice_item_id: int, quantity: int}>  $items
     */
    private function assertReturnQuantities(SalesInvoice $invoice, array $items, ?int $ignoreCreditNoteId = null): void
    {
        $remaining = $this->remainingQuantities($invoice, $ignoreCreditNoteId);
        $invoiceItemIds = $invoice->items->pluck('id')->all();
        $requestedByItem = [];

        foreach ($items as $index => $item) {
            $itemId = $item['sales_invoice_item_id'];

            if (! in_array($itemId, $invoiceItemIds, true)) {
                throw ValidationException::withMessages([
                    "items.$index.sales_invoice_item_id" => 'Each return line must belong to the selected sales invoice.',
                ]);
            }

            $requestedByItem[$itemId] = ($requestedByItem[$itemId] ?? 0) + $item['quantity'];
            $available = $remaining[$itemId] ?? 0;

            if ($requestedByItem[$itemId] > $available) {
                throw ValidationException::withMessages([
                    "items.$index.quantity" => "Return quantity cannot exceed the remaining sold quantity ({$available}).",
                ]);
            }
        }
    }

    /**
     * @param  list<array{sales_invoice_item_id: int, quantity: int}>  $items
     * @return array<string, mixed>
     */
    private function calculate(SalesInvoice $invoice, array $items): array
    {
        $invoiceItems = $invoice->items->keyBy('id');

        $lines = collect($items)->map(function (array $item) use ($invoiceItems): array {
            /** @var SalesInvoiceItem $invoiceItem */
            $invoiceItem = $invoiceItems->get($item['sales_invoice_item_id']);

            return [
                'sales_invoice_item_id' => $invoiceItem->id,
                'product_id' => $invoiceItem->product_id,
                'quantity' => $item['quantity'],
                'unit_price_paise' => $invoiceItem->unit_price_paise,
                'tax_percent' => $invoiceItem->tax_percent,
            ];
        })->all();

        $totals = $this->calculator->calculate($lines, 'unit_price_paise');
        $itemIdsByProduct = collect($lines)->pluck('sales_invoice_item_id', 'product_id');

        $totals['lines'] = collect($totals['lines'])->map(function (array $line) use ($itemIdsByProduct): array {
            return [
                'sales_invoice_item_id' => $itemIdsByProduct[$line['product_id']],
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'unit_price_paise' => $line['unit_price_paise'],
                'tax_percent' => $line['tax_percent'],
                'line_subtotal_paise' => $line['line_subtotal_paise'],
                'line_tax_paise' => $line['line_tax_paise'],
                'line_total_paise' => $line['line_total_paise'],
            ];
        })->all();

        return $totals;
    }
}
