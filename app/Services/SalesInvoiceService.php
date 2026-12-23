<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\Product;
use App\Models\SalesInvoice;
use Illuminate\Support\Facades\DB;

class SalesInvoiceService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private StockService $stock,
    ) {}

    /**
     * @param  array{
     *     customer_id: int,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int}>,
     *     amount_received_paise: int
     * }  $payload
     */
    public function updateDraft(SalesInvoice $invoice, array $payload): SalesInvoice
    {
        return DB::transaction(function () use ($invoice, $payload): SalesInvoice {
            $locked = SalesInvoice::query()
                ->whereKey($invoice->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== DocumentStatus::Draft) {
                throw new InvalidInvoiceStateException('Only draft invoices can be edited.');
            }

            $lines = $this->snapshotLines($payload['items']);
            $totals = $this->calculator->calculate($lines);
            $amountReceivedPaise = $payload['amount_received_paise'];
            $grandTotalPaise = $totals['grand_total_paise'];

            $locked->update([
                'customer_id' => $payload['customer_id'],
                'invoice_date' => $payload['invoice_date'],
                'notes' => $payload['notes'],
                'subtotal_paise' => $totals['subtotal_paise'],
                'tax_paise' => $totals['tax_paise'],
                'round_off_paise' => $totals['round_off_paise'],
                'grand_total_paise' => $grandTotalPaise,
                'amount_received_paise' => $amountReceivedPaise,
                'balance_returned_paise' => max(0, $amountReceivedPaise - $grandTotalPaise),
                'payment_status' => $this->paymentStatus($amountReceivedPaise, $grandTotalPaise),
            ]);

            $locked->items()->delete();
            $locked->items()->createMany($totals['lines']);

            return $locked->refresh()->load(['customer', 'items', 'payments']);
        });
    }

    public function cancel(SalesInvoice $invoice, string $reason): SalesInvoice
    {
        return DB::transaction(function () use ($invoice, $reason): SalesInvoice {
            $locked = SalesInvoice::query()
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

            return $locked->refresh()->load(['customer', 'items', 'payments']);
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: int}>  $items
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
                'unit_price_paise' => $product->unit_price_paise,
                'tax_percent' => $product->tax_percent,
            ];
        })->all();
    }

    private function paymentStatus(int $amountReceivedPaise, int $grandTotalPaise): PaymentStatus
    {
        if ($amountReceivedPaise <= 0) {
            return PaymentStatus::Unpaid;
        }

        if ($amountReceivedPaise < $grandTotalPaise) {
            return PaymentStatus::Partial;
        }

        return PaymentStatus::Paid;
    }
}
