<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\DebitNote;
use App\Models\DebitNoteItem;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DebitNoteService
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
    public function remainingQuantities(PurchaseInvoice $invoice, ?int $ignoreDebitNoteId = null): array
    {
        $invoice->loadMissing('items');

        $returned = DebitNoteItem::query()
            ->selectRaw('purchase_invoice_item_id, SUM(quantity) as returned_quantity')
            ->whereIn('purchase_invoice_item_id', $invoice->items->pluck('id'))
            ->whereHas('debitNote', function ($query) use ($ignoreDebitNoteId): void {
                $query->where('status', DocumentStatus::Posted)
                    ->when($ignoreDebitNoteId !== null, fn ($query) => $query->whereKeyNot($ignoreDebitNoteId));
            })
            ->groupBy('purchase_invoice_item_id')
            ->pluck('returned_quantity', 'purchase_invoice_item_id');

        return $invoice->items
            ->mapWithKeys(fn (PurchaseInvoiceItem $item): array => [
                $item->id => max(0, $item->quantity - (int) ($returned[$item->id] ?? 0)),
            ])
            ->all();
    }

    /**
     * @param  array{
     *     purchase_invoice_id: int,
     *     note_date: string,
     *     reason: string,
     *     items: list<array{purchase_invoice_item_id: int, quantity: int}>
     * }  $payload
     */
    public function createDraft(array $payload): DebitNote
    {
        return DB::transaction(function () use ($payload): DebitNote {
            $invoice = PurchaseInvoice::query()
                ->whereKey($payload['purchase_invoice_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $invoice->load('items');
            $this->assertInvoiceCanReceiveReturns($invoice);
            $this->assertReturnQuantities($invoice, $payload['items']);

            $totals = $this->calculate($invoice, $payload['items']);

            $note = DebitNote::query()->create([
                'note_number' => 'DRAFT-'.Str::uuid(),
                'purchase_invoice_id' => $invoice->id,
                'vendor_id' => $invoice->vendor_id,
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

            return $note->refresh()->load(['vendor', 'purchaseInvoice', 'items.purchaseInvoiceItem']);
        });
    }

    public function post(DebitNote $note): DebitNote
    {
        return DB::transaction(function () use ($note): DebitNote {
            $locked = DebitNote::query()
                ->whereKey($note->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::Draft) {
                throw new InvalidInvoiceStateException('Only draft debit notes can be posted.');
            }

            $locked->load('items');

            if ($locked->items->isEmpty()) {
                throw new InvalidInvoiceStateException('Add at least one item before posting.');
            }

            $invoice = PurchaseInvoice::query()
                ->whereKey($locked->purchase_invoice_id)
                ->lockForUpdate()
                ->firstOrFail();

            $invoice->load('items');
            $this->assertInvoiceCanReceiveReturns($invoice);
            $this->assertReturnQuantities(
                $invoice,
                $locked->items->map(fn ($item): array => [
                    'purchase_invoice_item_id' => $item->purchase_invoice_item_id,
                    'quantity' => $item->quantity,
                ])->all(),
                $locked->id,
            );

            $locked->update([
                'note_number' => $this->numbers->next(NumberSequenceType::DebitNote),
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
            ]);

            $this->stock->debitNote(
                $locked->items->map(fn ($item): array => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ])->all(),
                $locked,
            );

            $this->balances->refreshPurchaseInvoice($invoice);

            return $locked->refresh()->load(['vendor', 'purchaseInvoice', 'items.purchaseInvoiceItem']);
        });
    }

    public function cancel(DebitNote $note, string $reason): DebitNote
    {
        return DB::transaction(function () use ($note, $reason): DebitNote {
            $locked = DebitNote::query()
                ->whereKey($note->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new InvalidInvoiceStateException('This debit note is already cancelled.');
            }

            if ($locked->status === DocumentStatus::Posted) {
                $invoice = PurchaseInvoice::query()
                    ->whereKey($locked->purchase_invoice_id)
                    ->lockForUpdate()
                    ->firstOrFail();

                $this->stock->reversal($locked, $reason);

                $locked->update([
                    'status' => DocumentStatus::Cancelled,
                    'cancelled_at' => now(),
                    'cancel_reason' => $reason,
                ]);

                $this->balances->refreshPurchaseInvoice($invoice);

                return $locked->refresh()->load(['vendor', 'purchaseInvoice', 'items.purchaseInvoiceItem']);
            }

            $locked->update([
                'status' => DocumentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $locked->refresh()->load(['vendor', 'purchaseInvoice', 'items.purchaseInvoiceItem']);
        });
    }

    private function assertInvoiceCanReceiveReturns(PurchaseInvoice $invoice): void
    {
        if ($invoice->status !== DocumentStatus::Posted) {
            throw ValidationException::withMessages([
                'purchase_invoice_id' => 'Debit notes can only be created against a posted purchase invoice.',
            ]);
        }
    }

    /**
     * @param  list<array{purchase_invoice_item_id: int, quantity: int}>  $items
     */
    private function assertReturnQuantities(PurchaseInvoice $invoice, array $items, ?int $ignoreDebitNoteId = null): void
    {
        $remaining = $this->remainingQuantities($invoice, $ignoreDebitNoteId);
        $invoiceItemIds = $invoice->items->pluck('id')->all();
        $requestedByItem = [];

        foreach ($items as $index => $item) {
            $itemId = $item['purchase_invoice_item_id'];

            if (! in_array($itemId, $invoiceItemIds, true)) {
                throw ValidationException::withMessages([
                    "items.$index.purchase_invoice_item_id" => 'Each return line must belong to the selected purchase invoice.',
                ]);
            }

            $requestedByItem[$itemId] = ($requestedByItem[$itemId] ?? 0) + $item['quantity'];
            $available = $remaining[$itemId] ?? 0;

            if ($requestedByItem[$itemId] > $available) {
                throw ValidationException::withMessages([
                    "items.$index.quantity" => "Return quantity cannot exceed the remaining purchased quantity ({$available}).",
                ]);
            }
        }
    }

    /**
     * @param  list<array{purchase_invoice_item_id: int, quantity: int}>  $items
     * @return array<string, mixed>
     */
    private function calculate(PurchaseInvoice $invoice, array $items): array
    {
        $invoiceItems = $invoice->items->keyBy('id');

        $lines = collect($items)->map(function (array $item) use ($invoiceItems): array {
            /** @var PurchaseInvoiceItem $invoiceItem */
            $invoiceItem = $invoiceItems->get($item['purchase_invoice_item_id']);

            return [
                'purchase_invoice_item_id' => $invoiceItem->id,
                'product_id' => $invoiceItem->product_id,
                'quantity' => $item['quantity'],
                'unit_cost_paise' => $invoiceItem->unit_cost_paise,
                'tax_percent' => $invoiceItem->tax_percent,
            ];
        })->all();

        $totals = $this->calculator->calculate($lines, 'unit_cost_paise');
        $itemIdsByProduct = collect($lines)->pluck('purchase_invoice_item_id', 'product_id');

        $totals['lines'] = collect($totals['lines'])->map(function (array $line) use ($itemIdsByProduct): array {
            return [
                'purchase_invoice_item_id' => $itemIdsByProduct[$line['product_id']],
                'product_id' => $line['product_id'],
                'quantity' => $line['quantity'],
                'unit_cost_paise' => $line['unit_cost_paise'],
                'tax_percent' => $line['tax_percent'],
                'line_subtotal_paise' => $line['line_subtotal_paise'],
                'line_tax_paise' => $line['line_tax_paise'],
                'line_total_paise' => $line['line_total_paise'],
            ];
        })->all();

        return $totals;
    }
}
