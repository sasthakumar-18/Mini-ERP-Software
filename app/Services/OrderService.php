<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\NumberSequenceType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\AmountReceivedBelowTotalException;
use App\Jobs\SendOrderConfirmation;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class OrderService
{
    public function __construct(
        private InvoiceCalculator $calculator,
        private StockService $stock,
        private DocumentNumberService $numbers,
        private InvoiceQuoteService $quotes,
    ) {}

    /**
     * @param  array{customer_email: string, customer_name: string, items: list<array{product_id: int, quantity: int, unit_price_paise?: int|null}>, amount_received: int, payment_status?: string, payment_method?: string|null}  $payload
     * @return array{invoice: SalesInvoice, created: bool}
     */
    public function place(array $payload, ?string $idempotencyKey = null): array
    {
        if ($idempotencyKey !== null) {
            $existing = $this->findByIdempotencyKey($idempotencyKey);

            if ($existing !== null) {
                return ['invoice' => $existing, 'created' => false];
            }
        }

        try {
            $invoice = DB::transaction(function () use ($payload, $idempotencyKey): SalesInvoice {
                if ($idempotencyKey !== null) {
                    $existing = SalesInvoice::query()
                        ->where('idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();

                    if ($existing !== null) {
                        return $existing->load(['customer', 'items', 'payments']);
                    }
                }

                return $this->createPostedSale($payload, $idempotencyKey);
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ($idempotencyKey === null) {
                throw $exception;
            }

            $existing = $this->findByIdempotencyKey($idempotencyKey);

            if ($existing === null) {
                throw $exception;
            }

            return ['invoice' => $existing, 'created' => false];
        }

        $created = $idempotencyKey === null
            || $invoice->wasRecentlyCreated;

        if ($created) {
            SendOrderConfirmation::dispatch($invoice)->afterCommit();
        }

        return [
            'invoice' => $invoice->load(['customer', 'items', 'payments']),
            'created' => $created,
        ];
    }

    /**
     * @param  array{customer_email: string, customer_name: string, items: list<array{product_id: int, quantity: int, unit_price_paise?: int|null}>, amount_received: int, payment_status?: string, payment_method?: string|null}  $payload
     */
    private function createPostedSale(array $payload, ?string $idempotencyKey): SalesInvoice
    {
        $customer = $this->findOrCreateCustomer($payload['customer_email'], $payload['customer_name']);
        $lines = $this->snapshotLines($payload['items']);
        $stockLines = array_map(fn (array $line): array => [
            'product_id' => $line['product_id'],
            'quantity' => $line['quantity'],
        ], $lines);

        $this->stock->assertAvailableForSale($stockLines);

        $totals = $this->calculator->calculate($lines);
        $isPaid = ($payload['payment_status'] ?? PaymentStatus::Paid->value) !== PaymentStatus::Unpaid->value;
        $amountReceivedPaise = $isPaid ? (int) $payload['amount_received'] : 0;

        if ($isPaid && $amountReceivedPaise < $totals['grand_total_paise']) {
            throw new AmountReceivedBelowTotalException($amountReceivedPaise, $totals['grand_total_paise']);
        }

        $invoice = SalesInvoice::query()->create([
            'invoice_number' => $this->numbers->next(NumberSequenceType::SalesInvoice),
            'customer_id' => $customer->id,
            'status' => DocumentStatus::Posted,
            'invoice_date' => now()->toDateString(),
            'subtotal_paise' => $totals['subtotal_paise'],
            'tax_paise' => $totals['tax_paise'],
            'round_off_paise' => $totals['round_off_paise'],
            'grand_total_paise' => $totals['grand_total_paise'],
            'amount_received_paise' => $amountReceivedPaise,
            'balance_returned_paise' => $isPaid ? $amountReceivedPaise - $totals['grand_total_paise'] : 0,
            'paid_paise' => $isPaid ? $totals['grand_total_paise'] : 0,
            'credited_paise' => 0,
            'payment_status' => $isPaid ? PaymentStatus::Paid : PaymentStatus::Unpaid,
            'idempotency_key' => $idempotencyKey,
            'posted_at' => now(),
        ]);

        $invoice->items()->createMany($totals['lines']);

        if ($isPaid) {
            $invoice->payments()->create([
                'amount_paise' => $totals['grand_total_paise'],
                'method' => PaymentMethod::tryFrom((string) ($payload['payment_method'] ?? '')) ?? PaymentMethod::Cash,
                'paid_at' => now(),
            ]);
        }

        $this->stock->sale($stockLines, $invoice);

        return $invoice;
    }

    private function findOrCreateCustomer(string $email, string $name): Customer
    {
        $customer = Customer::withTrashed()
            ->where('email', $email)
            ->lockForUpdate()
            ->first();

        if ($customer !== null) {
            if ($customer->trashed()) {
                $customer->restore();
            }

            return $customer;
        }

        try {
            return Customer::query()->create([
                'name' => $name,
                'email' => $email,
            ]);
        } catch (UniqueConstraintViolationException) {
            return Customer::query()->where('email', $email)->firstOrFail();
        }
    }

    /**
     * @param  list<array{product_id: int, quantity: int, unit_price_paise?: int|null}>  $items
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
                'unit_price_paise' => $this->quotes->unitPricePaise($product, $item),
                'tax_percent' => $product->tax_percent,
            ];
        })->all();
    }

    private function findByIdempotencyKey(string $idempotencyKey): ?SalesInvoice
    {
        return SalesInvoice::query()
            ->with(['customer', 'items', 'payments'])
            ->where('idempotency_key', $idempotencyKey)
            ->first();
    }
}
