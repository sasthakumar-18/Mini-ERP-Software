<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\Vendor;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportService
{
    public function __construct(private InvoiceBalanceService $balances) {}

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: LengthAwarePaginator<int, SalesInvoice>,
     *     totals: array{count: int, subtotal_paise: int, tax_paise: int, grand_total_paise: int}
     * }
     */
    public function sales(array $filters): array
    {
        $query = $this->salesQuery($filters);

        return [
            'rows' => (clone $query)->paginate(25)->withQueryString(),
            'totals' => $this->invoiceTotals($query),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportSales(array $filters): StreamedResponse
    {
        $query = $this->salesQuery($filters);
        $totals = $this->invoiceTotals($query);
        $rows = $query->get();

        return $this->csvDownload('sales-report.csv', [
            'Invoice',
            'Date',
            'Customer',
            'Status',
            'Payment',
            'Subtotal',
            'Tax',
            'Grand total',
        ], $rows->map(fn (SalesInvoice $invoice): array => [
            $invoice->invoice_number,
            $invoice->invoice_date?->toDateString(),
            $invoice->customer?->name,
            $invoice->status->value,
            $invoice->payment_status->value,
            $this->csvMoney($invoice->subtotal_paise),
            $this->csvMoney($invoice->tax_paise),
            $this->csvMoney($invoice->grand_total_paise),
        ]), [
            'Totals',
            $totals['count'].' invoices',
            '',
            '',
            '',
            $this->csvMoney($totals['subtotal_paise']),
            $this->csvMoney($totals['tax_paise']),
            $this->csvMoney($totals['grand_total_paise']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: LengthAwarePaginator<int, PurchaseInvoice>,
     *     totals: array{count: int, subtotal_paise: int, tax_paise: int, grand_total_paise: int}
     * }
     */
    public function purchases(array $filters): array
    {
        $query = $this->purchaseQuery($filters);

        return [
            'rows' => (clone $query)->paginate(25)->withQueryString(),
            'totals' => $this->invoiceTotals($query),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportPurchases(array $filters): StreamedResponse
    {
        $query = $this->purchaseQuery($filters);
        $totals = $this->invoiceTotals($query);
        $rows = $query->get();

        return $this->csvDownload('purchase-report.csv', [
            'Invoice',
            'Vendor bill',
            'Date',
            'Vendor',
            'Status',
            'Payment',
            'Subtotal',
            'Tax',
            'Grand total',
        ], $rows->map(fn (PurchaseInvoice $invoice): array => [
            $invoice->invoice_number,
            $invoice->vendor_bill_number,
            $invoice->invoice_date?->toDateString(),
            $invoice->vendor?->name,
            $invoice->status->value,
            $invoice->payment_status->value,
            $this->csvMoney($invoice->subtotal_paise),
            $this->csvMoney($invoice->tax_paise),
            $this->csvMoney($invoice->grand_total_paise),
        ]), [
            'Totals',
            $totals['count'].' invoices',
            '',
            '',
            '',
            '',
            $this->csvMoney($totals['subtotal_paise']),
            $this->csvMoney($totals['tax_paise']),
            $this->csvMoney($totals['grand_total_paise']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: LengthAwarePaginator<int, Product>,
     *     totals: array{count: int, stock_on_hand: int, valuation_paise: int}
     * }
     */
    public function stockValuation(array $filters): array
    {
        $query = $this->stockValuationQuery($filters);
        $products = (clone $query)->paginate(25)->withQueryString();
        $products->setCollection(
            $products->getCollection()->map(fn (Product $product): Product => $this->withValuation($product))
        );

        return [
            'rows' => $products,
            'totals' => $this->stockValuationTotals($query),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportStockValuation(array $filters): StreamedResponse
    {
        $query = $this->stockValuationQuery($filters);
        $totals = $this->stockValuationTotals($query);
        $rows = $query->get()->map(fn (Product $product): Product => $this->withValuation($product));

        return $this->csvDownload('stock-valuation-report.csv', [
            'Code',
            'Product',
            'Stock on hand',
            'Unit price',
            'Valuation',
        ], $rows->map(fn (Product $product): array => [
            $product->code,
            $product->name,
            $product->stock_on_hand,
            $this->csvMoney($product->unit_price_paise),
            $this->csvMoney((int) $product->valuation_paise),
        ]), [
            'Totals',
            $totals['count'].' products',
            $totals['stock_on_hand'],
            '',
            $this->csvMoney($totals['valuation_paise']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: Collection<int, array<string, mixed>>,
     *     totals: array{count: int, invoiced_paise: int, paid_paise: int, credited_paise: int, outstanding_paise: int}
     * }
     */
    public function customerOutstanding(array $filters): array
    {
        $rows = $this->customerOutstandingRows($filters);

        return [
            'rows' => $rows,
            'totals' => $this->outstandingTotals($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportCustomerOutstanding(array $filters): StreamedResponse
    {
        $rows = $this->customerOutstandingRows($filters);
        $totals = $this->outstandingTotals($rows);

        return $this->csvDownload('customer-outstanding-report.csv', [
            'Customer',
            'Email',
            'Invoices',
            'Invoiced',
            'Paid',
            'Credited',
            'Outstanding',
        ], $rows->map(fn (array $row): array => [
            $row['name'],
            $row['email'],
            $row['invoice_count'],
            $this->csvMoney($row['invoiced_paise']),
            $this->csvMoney($row['paid_paise']),
            $this->csvMoney($row['credited_paise']),
            $this->csvMoney($row['outstanding_paise']),
        ]), [
            'Totals',
            $totals['count'].' customers',
            '',
            $this->csvMoney($totals['invoiced_paise']),
            $this->csvMoney($totals['paid_paise']),
            $this->csvMoney($totals['credited_paise']),
            $this->csvMoney($totals['outstanding_paise']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: Collection<int, array<string, mixed>>,
     *     totals: array{count: int, invoiced_paise: int, paid_paise: int, credited_paise: int, outstanding_paise: int}
     * }
     */
    public function vendorOutstanding(array $filters): array
    {
        $rows = $this->vendorOutstandingRows($filters);

        return [
            'rows' => $rows,
            'totals' => $this->outstandingTotals($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportVendorOutstanding(array $filters): StreamedResponse
    {
        $rows = $this->vendorOutstandingRows($filters);
        $totals = $this->outstandingTotals($rows);

        return $this->csvDownload('vendor-outstanding-report.csv', [
            'Vendor',
            'Email',
            'Invoices',
            'Invoiced',
            'Paid',
            'Debited',
            'Outstanding',
        ], $rows->map(fn (array $row): array => [
            $row['name'],
            $row['email'],
            $row['invoice_count'],
            $this->csvMoney($row['invoiced_paise']),
            $this->csvMoney($row['paid_paise']),
            $this->csvMoney($row['credited_paise']),
            $this->csvMoney($row['outstanding_paise']),
        ]), [
            'Totals',
            $totals['count'].' vendors',
            '',
            $this->csvMoney($totals['invoiced_paise']),
            $this->csvMoney($totals['paid_paise']),
            $this->csvMoney($totals['credited_paise']),
            $this->csvMoney($totals['outstanding_paise']),
        ]);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     rows: Collection<int, array<string, mixed>>,
     *     totals: array{
     *         count: int,
     *         days_0_30_paise: int,
     *         days_31_60_paise: int,
     *         days_61_90_paise: int,
     *         days_over_90_paise: int,
     *         outstanding_paise: int
     *     }
     * }
     */
    public function ageing(array $filters): array
    {
        $rows = $this->ageingRows($filters);

        return [
            'rows' => $rows,
            'totals' => $this->ageingTotals($rows),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     */
    public function exportAgeing(array $filters): StreamedResponse
    {
        $rows = $this->ageingRows($filters);
        $totals = $this->ageingTotals($rows);
        $side = (string) ($filters['side'] ?? 'receivable');
        $partyLabel = $side === 'payable' ? 'Vendor' : 'Customer';

        return $this->csvDownload('ageing-report.csv', [
            $partyLabel,
            'Email',
            'Invoices',
            '0 to 30',
            '31 to 60',
            '61 to 90',
            'Over 90',
            'Outstanding',
        ], $rows->map(fn (array $row): array => [
            $row['name'],
            $row['email'],
            $row['invoice_count'],
            $this->csvMoney($row['days_0_30_paise']),
            $this->csvMoney($row['days_31_60_paise']),
            $this->csvMoney($row['days_61_90_paise']),
            $this->csvMoney($row['days_over_90_paise']),
            $this->csvMoney($row['outstanding_paise']),
        ]), [
            'Totals',
            $totals['count'].' '.$partyLabel.'s',
            '',
            $this->csvMoney($totals['days_0_30_paise']),
            $this->csvMoney($totals['days_31_60_paise']),
            $this->csvMoney($totals['days_61_90_paise']),
            $this->csvMoney($totals['days_over_90_paise']),
            $this->csvMoney($totals['outstanding_paise']),
        ]);
    }

    /**
     * @return Collection<int, Customer>
     */
    public function customers(): Collection
    {
        return Customer::query()
            ->withTrashed()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    /**
     * @return Collection<int, Vendor>
     */
    public function vendors(): Collection
    {
        return Vendor::query()
            ->withTrashed()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SalesInvoice>
     */
    private function salesQuery(array $filters): Builder
    {
        $search = (string) ($filters['q'] ?? '');

        return SalesInvoice::query()
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
                'creator',
                'updater',
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, string $fromDate) => $query->whereDate('invoice_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, string $toDate) => $query->whereDate('invoice_date', '<=', $toDate))
            ->when($filters['customer_id'] ?? null, fn (Builder $query, int|string $customerId) => $query->where('customer_id', $customerId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, string $paymentStatus) => $query->where('payment_status', $paymentStatus))
            ->orderByDesc('invoice_date')
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseInvoice>
     */
    private function purchaseQuery(array $filters): Builder
    {
        $search = (string) ($filters['q'] ?? '');

        return PurchaseInvoice::query()
            ->with([
                'vendor' => fn ($query) => $query->withTrashed(),
                'creator',
                'updater',
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhere('vendor_bill_number', 'like', '%'.$search.'%')
                        ->orWhereHas('vendor', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, string $fromDate) => $query->whereDate('invoice_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, string $toDate) => $query->whereDate('invoice_date', '<=', $toDate))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int|string $vendorId) => $query->where('vendor_id', $vendorId))
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, string $paymentStatus) => $query->where('payment_status', $paymentStatus))
            ->orderByDesc('invoice_date')
            ->orderByDesc('id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Product>
     */
    private function stockValuationQuery(array $filters): Builder
    {
        $search = (string) ($filters['q'] ?? '');

        return Product::query()
            ->with(['creator', 'updater'])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                });
            })
            ->when((bool) ($filters['active_only'] ?? false), fn (Builder $query) => $query->where('is_active', true))
            ->orderBy('name')
            ->orderBy('id');
    }

    /**
     * @param  Builder<SalesInvoice>|Builder<PurchaseInvoice>  $query
     * @return array{count: int, subtotal_paise: int, tax_paise: int, grand_total_paise: int}
     */
    private function invoiceTotals(Builder $query): array
    {
        $totals = (clone $query)
            ->reorder()
            ->toBase()
            ->selectRaw('COUNT(*) as invoice_count, COALESCE(SUM(subtotal_paise), 0) as subtotal_paise, COALESCE(SUM(tax_paise), 0) as tax_paise, COALESCE(SUM(grand_total_paise), 0) as grand_total_paise')
            ->first();

        return [
            'count' => (int) ($totals->invoice_count ?? 0),
            'subtotal_paise' => (int) ($totals->subtotal_paise ?? 0),
            'tax_paise' => (int) ($totals->tax_paise ?? 0),
            'grand_total_paise' => (int) ($totals->grand_total_paise ?? 0),
        ];
    }

    /**
     * @param  Builder<Product>  $query
     * @return array{count: int, stock_on_hand: int, valuation_paise: int}
     */
    private function stockValuationTotals(Builder $query): array
    {
        $totals = (clone $query)
            ->reorder()
            ->toBase()
            ->selectRaw('COUNT(*) as product_count, COALESCE(SUM(stock_on_hand), 0) as stock_on_hand, COALESCE(SUM(stock_on_hand * unit_price_paise), 0) as valuation_paise')
            ->first();

        return [
            'count' => (int) ($totals->product_count ?? 0),
            'stock_on_hand' => (int) ($totals->stock_on_hand ?? 0),
            'valuation_paise' => (int) ($totals->valuation_paise ?? 0),
        ];
    }

    private function withValuation(Product $product): Product
    {
        $product->valuation_paise = $product->stock_on_hand * $product->unit_price_paise;

        return $product;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function customerOutstandingRows(array $filters): Collection
    {
        $search = (string) ($filters['q'] ?? '');
        $includeSettled = (bool) ($filters['include_settled'] ?? false);

        $invoices = SalesInvoice::query()
            ->with(['customer' => fn ($query) => $query->withTrashed()])
            ->where('status', DocumentStatus::Posted)
            ->when($filters['customer_id'] ?? null, fn (Builder $query, int|string $customerId) => $query->where('customer_id', $customerId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereHas('customer', function (Builder $query) use ($search): void {
                    $query->withTrashed()
                        ->where(function (Builder $query) use ($search): void {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy('customer_id')
            ->orderBy('id')
            ->get();

        return $invoices
            ->groupBy('customer_id')
            ->map(function (Collection $customerInvoices): array {
                /** @var SalesInvoice $first */
                $first = $customerInvoices->first();
                $invoiced = 0;
                $paid = 0;
                $credited = 0;
                $outstanding = 0;

                foreach ($customerInvoices as $invoice) {
                    $invoicePaid = (int) $invoice->paid_paise;
                    $invoiceCredited = (int) $invoice->credited_paise;
                    $invoiced += $invoice->grand_total_paise;
                    $paid += $invoicePaid;
                    $credited += $invoiceCredited;
                    $outstanding += $invoice->balance_paise;
                }

                return [
                    'id' => $first->customer_id,
                    'name' => $first->customer?->name ?? 'Unknown customer',
                    'email' => $first->customer?->email ?? '',
                    'invoice_count' => $customerInvoices->count(),
                    'invoiced_paise' => $invoiced,
                    'paid_paise' => $paid,
                    'credited_paise' => $credited,
                    'outstanding_paise' => $outstanding,
                ];
            })
            ->filter(fn (array $row): bool => $includeSettled || $row['outstanding_paise'] > 0)
            ->sortBy([
                ['name', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function vendorOutstandingRows(array $filters): Collection
    {
        $search = (string) ($filters['q'] ?? '');
        $includeSettled = (bool) ($filters['include_settled'] ?? false);

        $invoices = PurchaseInvoice::query()
            ->with(['vendor' => fn ($query) => $query->withTrashed()])
            ->where('status', DocumentStatus::Posted)
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, int|string $vendorId) => $query->where('vendor_id', $vendorId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereHas('vendor', function (Builder $query) use ($search): void {
                    $query->withTrashed()
                        ->where(function (Builder $query) use ($search): void {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy('vendor_id')
            ->orderBy('id')
            ->get();

        return $invoices
            ->groupBy('vendor_id')
            ->map(function (Collection $vendorInvoices): array {
                /** @var PurchaseInvoice $first */
                $first = $vendorInvoices->first();
                $invoiced = 0;
                $paid = 0;
                $debited = 0;
                $outstanding = 0;

                foreach ($vendorInvoices as $invoice) {
                    $invoicePaid = (int) $invoice->paid_paise;
                    $invoiceDebited = (int) $invoice->debited_paise;
                    $invoiced += $invoice->grand_total_paise;
                    $paid += $invoicePaid;
                    $debited += $invoiceDebited;
                    $outstanding += $invoice->balance_paise;
                }

                return [
                    'id' => $first->vendor_id,
                    'name' => $first->vendor?->name ?? 'Unknown vendor',
                    'email' => $first->vendor?->email ?? '',
                    'invoice_count' => $vendorInvoices->count(),
                    'invoiced_paise' => $invoiced,
                    'paid_paise' => $paid,
                    'credited_paise' => $debited,
                    'outstanding_paise' => $outstanding,
                ];
            })
            ->filter(fn (array $row): bool => $includeSettled || $row['outstanding_paise'] > 0)
            ->sortBy([
                ['name', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{count: int, invoiced_paise: int, paid_paise: int, credited_paise: int, outstanding_paise: int}
     */
    private function outstandingTotals(Collection $rows): array
    {
        return [
            'count' => $rows->count(),
            'invoiced_paise' => (int) $rows->sum('invoiced_paise'),
            'paid_paise' => (int) $rows->sum('paid_paise'),
            'credited_paise' => (int) $rows->sum('credited_paise'),
            'outstanding_paise' => (int) $rows->sum('outstanding_paise'),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Collection<int, array<string, mixed>>
     */
    private function ageingRows(array $filters): Collection
    {
        $side = (string) ($filters['side'] ?? 'receivable');
        $search = (string) ($filters['q'] ?? '');
        $asOf = now();

        if ($side === 'payable') {
            $invoices = PurchaseInvoice::query()
                ->with(['vendor' => fn ($query) => $query->withTrashed()])
                ->where('status', DocumentStatus::Posted)
                ->when($filters['vendor_id'] ?? null, fn (Builder $query, int|string $vendorId) => $query->where('vendor_id', $vendorId))
                ->when($search !== '', function (Builder $query) use ($search): void {
                    $query->whereHas('vendor', function (Builder $query) use ($search): void {
                        $query->withTrashed()
                            ->where(function (Builder $query) use ($search): void {
                                $query->where('name', 'like', '%'.$search.'%')
                                    ->orWhere('email', 'like', '%'.$search.'%');
                            });
                    });
                })
                ->orderBy('vendor_id')
                ->orderBy('id')
                ->get()
                ->filter(fn (PurchaseInvoice $invoice): bool => $invoice->balance_paise > 0);

            return $invoices
                ->groupBy('vendor_id')
                ->map(function (Collection $vendorInvoices) use ($asOf): array {
                    /** @var PurchaseInvoice $first */
                    $first = $vendorInvoices->first();

                    return $this->ageingPartyRow(
                        $first->vendor_id,
                        $first->vendor?->name ?? 'Unknown vendor',
                        $first->vendor?->email ?? '',
                        $vendorInvoices,
                        $asOf,
                    );
                })
                ->sortBy([
                    ['name', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();
        }

        $invoices = SalesInvoice::query()
            ->with(['customer' => fn ($query) => $query->withTrashed()])
            ->where('status', DocumentStatus::Posted)
            ->when($filters['customer_id'] ?? null, fn (Builder $query, int|string $customerId) => $query->where('customer_id', $customerId))
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->whereHas('customer', function (Builder $query) use ($search): void {
                    $query->withTrashed()
                        ->where(function (Builder $query) use ($search): void {
                            $query->where('name', 'like', '%'.$search.'%')
                                ->orWhere('email', 'like', '%'.$search.'%');
                        });
                });
            })
            ->orderBy('customer_id')
            ->orderBy('id')
            ->get()
            ->filter(fn (SalesInvoice $invoice): bool => $invoice->balance_paise > 0);

        return $invoices
            ->groupBy('customer_id')
            ->map(function (Collection $customerInvoices) use ($asOf): array {
                /** @var SalesInvoice $first */
                $first = $customerInvoices->first();

                return $this->ageingPartyRow(
                    $first->customer_id,
                    $first->customer?->name ?? 'Unknown customer',
                    $first->customer?->email ?? '',
                    $customerInvoices,
                    $asOf,
                );
            })
            ->sortBy([
                ['name', 'asc'],
                ['id', 'asc'],
            ])
            ->values();
    }

    /**
     * @param  Collection<int, SalesInvoice|PurchaseInvoice>  $invoices
     * @return array<string, mixed>
     */
    private function ageingPartyRow(
        int $id,
        string $name,
        string $email,
        Collection $invoices,
        CarbonInterface $asOf,
    ): array {
        $row = [
            'id' => $id,
            'name' => $name,
            'email' => $email,
            'invoice_count' => $invoices->count(),
            'days_0_30_paise' => 0,
            'days_31_60_paise' => 0,
            'days_61_90_paise' => 0,
            'days_over_90_paise' => 0,
            'outstanding_paise' => 0,
        ];

        foreach ($invoices as $invoice) {
            $bucket = $this->balances->ageingBucket(
                $this->balances->ageingDays($invoice->due_date, $invoice->invoice_date, $asOf),
            );
            $row[$bucket.'_paise'] += $invoice->balance_paise;
            $row['outstanding_paise'] += $invoice->balance_paise;
        }

        return $row;
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array{
     *     count: int,
     *     days_0_30_paise: int,
     *     days_31_60_paise: int,
     *     days_61_90_paise: int,
     *     days_over_90_paise: int,
     *     outstanding_paise: int
     * }
     */
    private function ageingTotals(Collection $rows): array
    {
        return [
            'count' => $rows->count(),
            'days_0_30_paise' => (int) $rows->sum('days_0_30_paise'),
            'days_31_60_paise' => (int) $rows->sum('days_31_60_paise'),
            'days_61_90_paise' => (int) $rows->sum('days_61_90_paise'),
            'days_over_90_paise' => (int) $rows->sum('days_over_90_paise'),
            'outstanding_paise' => (int) $rows->sum('outstanding_paise'),
        ];
    }

    /**
     * @param  list<string>  $headers
     * @param  Collection<int, array<int, mixed>>  $rows
     * @param  list<mixed>  $totals
     */
    private function csvDownload(string $filename, array $headers, Collection $rows, array $totals): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows, $totals): void {
            $handle = fopen('php://output', 'w');

            if ($handle === false) {
                return;
            }

            fputcsv($handle, $headers);

            foreach ($rows as $row) {
                fputcsv($handle, array_map($this->csvCell(...), $row));
            }

            fputcsv($handle, array_map($this->csvCell(...), $totals));
            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function csvMoney(int $paise): string
    {
        return Money::paiseToRupeeInput($paise);
    }

    private function csvCell(mixed $value): string
    {
        $value = (string) $value;

        if ($value !== '' && in_array($value[0], ['=', '+', '-', '@'], true)) {
            return "'".$value;
        }

        return $value;
    }
}
