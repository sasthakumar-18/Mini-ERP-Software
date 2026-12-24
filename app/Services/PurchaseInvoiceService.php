<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\DebitNoteItem;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseInvoiceItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PurchaseInvoiceService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private StockService $stock,
        private DocumentNumberService $numbers,
        private InvoiceBalanceService $balances,
    ) {}

    /**
     * @param  array{
     *     vendor_id: int,
     *     vendor_bill_number: string|null,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int, unit_cost_paise: int}>
     * }  $payload
     */
    public function createDraft(array $payload): PurchaseInvoice
    {
        return DB::transaction(function () use ($payload): PurchaseInvoice {
            $totals = $this->calculate($payload['items']);

            try {
                $invoice = PurchaseInvoice::query()->create([
                    'invoice_number' => 'DRAFT-'.Str::uuid(),
                    'vendor_id' => $payload['vendor_id'],
                    'vendor_bill_number' => $payload['vendor_bill_number'],
                    'status' => DocumentStatus::Draft,
                    'invoice_date' => $payload['invoice_date'],
                    'subtotal_paise' => $totals['subtotal_paise'],
                    'tax_paise' => $totals['tax_paise'],
                    'round_off_paise' => $totals['round_off_paise'],
                    'grand_total_paise' => $totals['grand_total_paise'],
                    'payment_status' => PaymentStatus::Unpaid,
                    'notes' => $payload['notes'],
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'vendor_bill_number' => 'This vendor bill number is already used for the selected vendor.',
                ]);
            }

            $invoice->update([
                'invoice_number' => 'DRAFT-'.$invoice->id,
            ]);
            $invoice->items()->createMany($totals['lines']);

            return $invoice->refresh()->load(['vendor', 'items']);
        });
    }

    /**
     * @param  array{
     *     vendor_id: int,
     *     vendor_bill_number: string|null,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int, unit_cost_paise: int}>
     * }  $payload
     */
    public function updateDraft(PurchaseInvoice $invoice, array $payload): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice, $payload): PurchaseInvoice {
            $locked = PurchaseInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $locked->canBeEdited()) {
                throw new InvalidInvoiceStateException($locked->editBlockedReason() ?? 'This invoice cannot be edited.');
            }

            $locked->load('items');
            $previousQuantities = $this->quantitiesByProduct($locked->items);
            $totals = $this->calculate($payload['items'], $locked);

            try {
                $locked->update([
                    'vendor_id' => $payload['vendor_id'],
                    'vendor_bill_number' => $payload['vendor_bill_number'],
                    'invoice_date' => $payload['invoice_date'],
                    'notes' => $payload['notes'],
                    'subtotal_paise' => $totals['subtotal_paise'],
                    'tax_paise' => $totals['tax_paise'],
                    'round_off_paise' => $totals['round_off_paise'],
                    'grand_total_paise' => $totals['grand_total_paise'],
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages([
                    'vendor_bill_number' => 'This vendor bill number is already used for the selected vendor.',
                ]);
            }

            $this->syncItems($locked, $totals['lines']);

            if ($locked->status === DocumentStatus::Posted) {
                $this->applyPostedPurchaseDelta($previousQuantities, $this->quantitiesFromLines($totals['lines']), $locked);
            }

            return $locked->refresh()->load(['vendor', 'items']);
        });
    }

    public function post(PurchaseInvoice $invoice): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice): PurchaseInvoice {
            $locked = PurchaseInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::Draft) {
                throw new InvalidInvoiceStateException('Only draft invoices can be posted.');
            }

            $locked->load('items');

            if ($locked->items->isEmpty()) {
                throw new InvalidInvoiceStateException('Add at least one item before posting.');
            }

            $locked->update([
                'invoice_number' => $this->numbers->next(NumberSequenceType::PurchaseInvoice),
                'status' => DocumentStatus::Posted,
                'posted_at' => now(),
            ]);

            $this->stock->purchase(
                $locked->items->map(fn ($item): array => [
                    'product_id' => $item->product_id,
                    'quantity' => $item->quantity,
                ])->all(),
                $locked,
            );

            return $locked->refresh()->load(['vendor', 'items']);
        });
    }

    public function cancel(PurchaseInvoice $invoice, string $reason): PurchaseInvoice
    {
        return DB::transaction(function () use ($invoice, $reason): PurchaseInvoice {
            $locked = PurchaseInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status === DocumentStatus::Cancelled) {
                throw new InvalidInvoiceStateException('This invoice is already cancelled.');
            }

            if ($this->balances->purchaseInvoiceHasActivePayments($locked)) {
                throw new InvalidInvoiceStateException('This invoice has active payments and cannot be cancelled until those payments are reversed.');
            }

            if ($locked->status === DocumentStatus::Posted) {
                $this->stock->reversal($locked, $reason);
            }

            $locked->update([
                'status' => DocumentStatus::Cancelled,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
            ]);

            return $locked->refresh()->load(['vendor', 'items']);
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: int, unit_cost_paise: int}>  $items
     * @return array<string, mixed>
     */
    private function calculate(array $items, ?PurchaseInvoice $invoice = null): array
    {
        return $this->calculator->calculate($this->snapshotLines($items, $invoice), 'unit_cost_paise');
    }

    /**
     * @param  list<array{product_id: int, quantity: int, unit_cost_paise: int}>  $items
     * @return list<array<string, mixed>>
     */
    private function snapshotLines(array $items, ?PurchaseInvoice $invoice = null): array
    {
        $productIds = collect($items)->pluck('product_id')->unique()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
        $existingItems = $invoice?->items->keyBy('product_id') ?? collect();
        $preserveSnapshots = $invoice?->status === DocumentStatus::Posted;

        return collect($items)->map(function (array $item) use ($products, $existingItems, $preserveSnapshots): array {
            $product = $products->get($item['product_id']);
            $existing = $existingItems->get($item['product_id']);

            if ($preserveSnapshots && $existing instanceof PurchaseInvoiceItem) {
                return [
                    'product_id' => $existing->product_id,
                    'product_code' => $existing->product_code,
                    'product_name' => $existing->product_name,
                    'quantity' => (int) $item['quantity'],
                    'unit_cost_paise' => (int) $item['unit_cost_paise'],
                    'tax_percent' => $existing->tax_percent,
                ];
            }

            return [
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => (int) $item['quantity'],
                'unit_cost_paise' => (int) $item['unit_cost_paise'],
                'tax_percent' => $product->tax_percent,
            ];
        })->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function syncItems(PurchaseInvoice $invoice, array $lines): void
    {
        $invoice->load('items');
        $existingItems = $invoice->items->keyBy('product_id');
        $keptProductIds = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $keptProductIds[] = $productId;
            $existing = $existingItems->get($productId);

            if ($existing instanceof PurchaseInvoiceItem) {
                $this->assertQuantityCoversReturns($existing, (int) $line['quantity']);
                $existing->update($line);

                continue;
            }

            $invoice->items()->create($line);
        }

        foreach ($existingItems as $item) {
            if (in_array($item->product_id, $keptProductIds, true)) {
                continue;
            }

            if ($item->debitNoteItems()->exists()) {
                throw ValidationException::withMessages([
                    'items' => 'A product with returns cannot be removed from this invoice.',
                ]);
            }

            $item->delete();
        }
    }

    private function assertQuantityCoversReturns(PurchaseInvoiceItem $item, int $quantity): void
    {
        $returned = (int) DebitNoteItem::query()
            ->where('purchase_invoice_item_id', $item->id)
            ->whereHas('debitNote', fn ($query) => $query->where('status', DocumentStatus::Posted))
            ->sum('quantity');

        if ($quantity < $returned) {
            throw ValidationException::withMessages([
                'items' => "Quantity cannot be less than the returned quantity ({$returned}).",
            ]);
        }
    }

    /**
     * @param  array<int, int>  $previousQuantities
     * @param  array<int, int>  $nextQuantities
     */
    private function applyPostedPurchaseDelta(array $previousQuantities, array $nextQuantities, PurchaseInvoice $invoice): void
    {
        $productIds = collect(array_keys($previousQuantities))
            ->merge(array_keys($nextQuantities))
            ->unique()
            ->sort()
            ->values();

        $purchaseLines = [];
        $removeLines = [];

        foreach ($productIds as $productId) {
            $delta = ($nextQuantities[$productId] ?? 0) - ($previousQuantities[$productId] ?? 0);

            if ($delta > 0) {
                $purchaseLines[] = [
                    'product_id' => $productId,
                    'quantity' => $delta,
                ];
            }

            if ($delta < 0) {
                $removeLines[] = [
                    'product_id' => $productId,
                    'quantity_change' => $delta,
                ];
            }
        }

        if ($removeLines !== []) {
            $this->stock->reversalLines($removeLines, $invoice, 'Invoice edited');
        }

        if ($purchaseLines !== []) {
            $this->stock->purchase($purchaseLines, $invoice);
        }
    }

    /**
     * @param  Collection<int, PurchaseInvoiceItem>  $items
     * @return array<int, int>
     */
    private function quantitiesByProduct($items): array
    {
        return $items
            ->mapWithKeys(fn (PurchaseInvoiceItem $item): array => [$item->product_id => $item->quantity])
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return array<int, int>
     */
    private function quantitiesFromLines(array $lines): array
    {
        $quantities = [];

        foreach ($lines as $line) {
            $quantities[(int) $line['product_id']] = (int) $line['quantity'];
        }

        return $quantities;
    }
}
