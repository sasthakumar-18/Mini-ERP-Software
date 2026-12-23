<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\Product;
use App\Models\PurchaseInvoice;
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

            if ($locked->status !== DocumentStatus::Draft) {
                throw new InvalidInvoiceStateException('Only draft invoices can be edited.');
            }

            $totals = $this->calculate($payload['items']);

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

            $locked->items()->delete();
            $locked->items()->createMany($totals['lines']);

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
    private function calculate(array $items): array
    {
        return $this->calculator->calculate($this->snapshotLines($items), 'unit_cost_paise');
    }

    /**
     * @param  list<array{product_id: int, quantity: int, unit_cost_paise: int}>  $items
     * @return list<array<string, mixed>>
     */
    private function snapshotLines(array $items): array
    {
        $productIds = collect($items)->pluck('product_id')->unique()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');

        return collect($items)->map(function (array $item) use ($products): array {
            $product = $products->get($item['product_id']);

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
}
