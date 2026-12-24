<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Exceptions\InvalidInvoiceStateException;
use App\Models\CreditNoteItem;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesInvoiceService
{
    /**
     * @var list<string>
     */
    public const SORT_COLUMNS = [
        'invoice_date',
        'invoice_number',
        'customer_name',
        'payment_status',
        'grand_total',
    ];

    /**
     * @var list<int>
     */
    public const PER_PAGE_OPTIONS = [10, 25, 50, 100];

    public const DEFAULT_SORT = 'invoice_date';

    public const DEFAULT_DIRECTION = 'desc';

    public const DEFAULT_PER_PAGE = 25;

    public function __construct(
        private InvoiceCalculator $calculator,
        private StockService $stock,
        private InvoiceBalanceService $balances,
    ) {}

    /**
     * @param  array{
     *     q?: string,
     *     from_date?: string|null,
     *     to_date?: string|null,
     *     status?: string|null,
     *     payment_status?: string|null,
     *     customer_id?: int|null,
     *     min_amount_paise?: int|null,
     *     max_amount_paise?: int|null,
     *     sort?: string,
     *     direction?: string,
     *     per_page?: int,
     *     ids?: list<int>
     * }  $filters
     * @return LengthAwarePaginator<int, SalesInvoice>
     */
    public function paginateList(array $filters): LengthAwarePaginator
    {
        $perPage = in_array($filters['per_page'] ?? self::DEFAULT_PER_PAGE, self::PER_PAGE_OPTIONS, true)
            ? (int) $filters['per_page']
            : self::DEFAULT_PER_PAGE;

        return $this->listQuery($filters)
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
            ])
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * @param  array{
     *     q?: string,
     *     from_date?: string|null,
     *     to_date?: string|null,
     *     status?: string|null,
     *     payment_status?: string|null,
     *     customer_id?: int|null,
     *     min_amount_paise?: int|null,
     *     max_amount_paise?: int|null,
     *     sort?: string,
     *     direction?: string,
     *     per_page?: int,
     *     ids?: list<int>
     * }  $filters
     * @return array{count: int, subtotal_paise: int, grand_total_paise: int}
     */
    public function listTotals(array $filters): array
    {
        $query = $this->listQuery($filters)
            ->where('sales_invoices.status', '!=', DocumentStatus::Cancelled->value);

        return [
            'count' => (clone $query)->count(),
            'subtotal_paise' => (int) (clone $query)->sum('sales_invoices.subtotal_paise'),
            'grand_total_paise' => (int) (clone $query)->sum('sales_invoices.grand_total_paise'),
        ];
    }

    /**
     * @param  array{
     *     q?: string,
     *     from_date?: string|null,
     *     to_date?: string|null,
     *     status?: string|null,
     *     payment_status?: string|null,
     *     customer_id?: int|null,
     *     min_amount_paise?: int|null,
     *     max_amount_paise?: int|null,
     *     sort?: string,
     *     direction?: string,
     *     per_page?: int,
     *     ids?: list<int>
     * }  $filters
     */
    public function exportList(array $filters): StreamedResponse
    {
        $invoices = $this->listQuery($filters)
            ->with(['customer' => fn ($query) => $query->withTrashed()])
            ->get();
        $totals = $this->listTotals($filters);

        return response()->streamDownload(function () use ($invoices, $totals): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Invoice', 'Date', 'Customer', 'Status', 'Payment', 'Grand total']);

            foreach ($invoices as $invoice) {
                fputcsv($handle, array_map($this->csvCell(...), [
                    $invoice->invoice_number,
                    $invoice->invoice_date?->toDateString(),
                    $invoice->customer?->name,
                    $invoice->status->value,
                    $invoice->payment_status->value,
                    Money::paiseToRupeeInput($invoice->grand_total_paise),
                ]));
            }

            fputcsv($handle, array_map($this->csvCell(...), [
                'Totals',
                $totals['count'].' invoices',
                '',
                '',
                '',
                Money::paiseToRupeeInput($totals['grand_total_paise']),
            ]));
            fclose($handle);
        }, 'sales-invoices.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @param  array{
     *     customer_id: int,
     *     invoice_date: string,
     *     notes: string|null,
     *     items: list<array{product_id: int, quantity: int, unit_price_paise?: int}>,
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

            if (! $locked->canBeEdited()) {
                throw new InvalidInvoiceStateException($locked->editBlockedReason() ?? 'This invoice cannot be edited.');
            }

            $locked->load('items');
            $previousQuantities = $this->quantitiesByProduct($locked->items);
            $lines = $this->snapshotLines($payload['items'], $locked);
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

            $this->syncItems($locked, $totals['lines']);

            if ($locked->status === DocumentStatus::Posted) {
                $this->applyPostedSaleDelta($previousQuantities, $this->quantitiesFromLines($totals['lines']), $locked);
            }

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

            if ($this->balances->salesInvoiceHasActivePayments($locked)) {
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

            return $locked->refresh()->load(['customer', 'items', 'payments']);
        });
    }

    /**
     * @param  list<array{product_id: int, quantity: int, unit_price_paise?: int}>  $items
     * @return list<array<string, mixed>>
     */
    private function snapshotLines(array $items, SalesInvoice $invoice): array
    {
        $productIds = collect($items)->pluck('product_id')->unique()->all();
        $products = Product::query()->whereIn('id', $productIds)->get()->keyBy('id');
        $existingItems = $invoice->items->keyBy('product_id');
        $preserveSnapshots = $invoice->status === DocumentStatus::Posted;

        return collect($items)->map(function (array $item) use ($products, $existingItems, $preserveSnapshots): array {
            $product = $products->get($item['product_id']);
            $existing = $existingItems->get($item['product_id']);
            $submittedRate = array_key_exists('unit_price_paise', $item) ? (int) $item['unit_price_paise'] : null;

            if ($preserveSnapshots && $existing instanceof SalesInvoiceItem) {
                return [
                    'product_id' => $existing->product_id,
                    'product_code' => $existing->product_code,
                    'product_name' => $existing->product_name,
                    'quantity' => (int) $item['quantity'],
                    'unit_price_paise' => $submittedRate ?? $existing->unit_price_paise,
                    'tax_percent' => $existing->tax_percent,
                ];
            }

            return [
                'product_id' => $product->id,
                'product_code' => $product->code,
                'product_name' => $product->name,
                'quantity' => (int) $item['quantity'],
                'unit_price_paise' => $submittedRate ?? $product->unit_price_paise,
                'tax_percent' => $product->tax_percent,
            ];
        })->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     */
    private function syncItems(SalesInvoice $invoice, array $lines): void
    {
        $invoice->load('items');
        $existingItems = $invoice->items->keyBy('product_id');
        $keptProductIds = [];

        foreach ($lines as $line) {
            $productId = (int) $line['product_id'];
            $keptProductIds[] = $productId;
            $existing = $existingItems->get($productId);

            if ($existing instanceof SalesInvoiceItem) {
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

            if ($item->creditNoteItems()->exists()) {
                throw ValidationException::withMessages([
                    'items' => 'A product with returns cannot be removed from this invoice.',
                ]);
            }

            $item->delete();
        }
    }

    private function assertQuantityCoversReturns(SalesInvoiceItem $item, int $quantity): void
    {
        $credited = (int) CreditNoteItem::query()
            ->where('sales_invoice_item_id', $item->id)
            ->whereHas('creditNote', fn ($query) => $query->where('status', DocumentStatus::Posted))
            ->sum('quantity');

        if ($quantity < $credited) {
            throw ValidationException::withMessages([
                'items' => "Quantity cannot be less than the returned quantity ({$credited}).",
            ]);
        }
    }

    /**
     * @param  array<int, int>  $previousQuantities
     * @param  array<int, int>  $nextQuantities
     */
    private function applyPostedSaleDelta(array $previousQuantities, array $nextQuantities, SalesInvoice $invoice): void
    {
        $productIds = collect(array_keys($previousQuantities))
            ->merge(array_keys($nextQuantities))
            ->unique()
            ->sort()
            ->values();

        $saleLines = [];
        $restoreLines = [];

        foreach ($productIds as $productId) {
            $delta = ($nextQuantities[$productId] ?? 0) - ($previousQuantities[$productId] ?? 0);

            if ($delta > 0) {
                $saleLines[] = [
                    'product_id' => $productId,
                    'quantity' => $delta,
                ];
            }

            if ($delta < 0) {
                $restoreLines[] = [
                    'product_id' => $productId,
                    'quantity_change' => abs($delta),
                ];
            }
        }

        if ($restoreLines !== []) {
            $this->stock->reversalLines($restoreLines, $invoice, 'Invoice edited');
        }

        if ($saleLines !== []) {
            $this->stock->sale($saleLines, $invoice);
        }
    }

    /**
     * @param  Collection<int, SalesInvoiceItem>  $items
     * @return array<int, int>
     */
    private function quantitiesByProduct($items): array
    {
        return $items
            ->mapWithKeys(fn (SalesInvoiceItem $item): array => [$item->product_id => $item->quantity])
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

    /**
     * @param  array{
     *     q?: string,
     *     from_date?: string|null,
     *     to_date?: string|null,
     *     status?: string|null,
     *     payment_status?: string|null,
     *     customer_id?: int|null,
     *     min_amount_paise?: int|null,
     *     max_amount_paise?: int|null,
     *     sort?: string,
     *     direction?: string,
     *     per_page?: int,
     *     ids?: list<int>
     * }  $filters
     * @return Builder<SalesInvoice>
     */
    private function listQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';
        $ids = $filters['ids'] ?? [];

        $query = SalesInvoice::query()
            ->select('sales_invoices.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('sales_invoices.invoice_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('sales_invoices.invoice_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('sales_invoices.invoice_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('sales_invoices.status', $status))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, $paymentStatus) => $query->where('sales_invoices.payment_status', $paymentStatus))
            ->when($filters['customer_id'] ?? null, fn (Builder $query, $customerId) => $query->where('sales_invoices.customer_id', $customerId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('sales_invoices.grand_total_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('sales_invoices.grand_total_paise', '<=', $filters['max_amount_paise']))
            ->when($ids !== [], fn (Builder $query) => $query->whereIn('sales_invoices.id', $ids));

        $this->applySort($query, $filters);

        return $query;
    }

    /**
     * @param  Builder<SalesInvoice>  $query
     * @param  array{sort?: string, direction?: string}  $filters
     */
    private function applySort(Builder $query, array $filters): void
    {
        $sort = in_array($filters['sort'] ?? self::DEFAULT_SORT, self::SORT_COLUMNS, true)
            ? $filters['sort']
            : self::DEFAULT_SORT;
        $direction = ($filters['direction'] ?? self::DEFAULT_DIRECTION) === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'invoice_number' => $query->orderBy('sales_invoices.invoice_number', $direction),
            'customer_name' => $query->orderBy(
                Customer::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('customers.id', 'sales_invoices.customer_id')
                    ->limit(1),
                $direction,
            ),
            'payment_status' => $direction === 'asc'
                ? $query->orderByRaw("case when sales_invoices.status = 'cancelled' then 'cancelled' else sales_invoices.payment_status end asc")
                : $query->orderByRaw("case when sales_invoices.status = 'cancelled' then 'cancelled' else sales_invoices.payment_status end desc"),
            'grand_total' => $query->orderBy('sales_invoices.grand_total_paise', $direction),
            default => $query->orderBy('sales_invoices.invoice_date', $direction),
        };

        $query->orderByDesc('sales_invoices.id');
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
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
