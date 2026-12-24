<?php

namespace App\Services;

use App\Enums\DocumentStatus;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\SalesInvoice;
use App\Models\SalesInvoiceItem;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

class DashboardService
{
    public function __construct(private PartyStatementService $statements) {}

    /**
     * @return array{
     *     today_sales_paise: int,
     *     month_sales_paise: int,
     *     month_purchases_paise: int,
     *     low_stock_count: int,
     *     total_receivable_paise: int,
     *     total_payable_paise: int,
     *     overdue_count: int
     * }
     */
    public function summary(): array
    {
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();
        $monthEnd = now()->endOfMonth()->toDateString();
        $threshold = (int) config('inventory.low_stock_threshold');

        return [
            'today_sales_paise' => $this->postedSalesTotal($today, $today),
            'month_sales_paise' => $this->postedSalesTotal($monthStart, $monthEnd),
            'month_purchases_paise' => $this->postedPurchasesTotal($monthStart, $monthEnd),
            'low_stock_count' => Product::query()->lowStock($threshold)->count(),
            'total_receivable_paise' => $this->statements->salesOutstandingPaise(),
            'total_payable_paise' => $this->statements->purchaseOutstandingPaise(),
            'overdue_count' => $this->overdueInvoiceCount($today),
        ];
    }

    /**
     * @return Collection<int, Product>
     */
    public function lowStockProducts(int $limit = 8): Collection
    {
        return Product::query()
            ->lowStock((int) config('inventory.low_stock_threshold'))
            ->orderBy('stock_on_hand')
            ->orderBy('name')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return Collection<int, SalesInvoice>
     */
    public function recentInvoices(int $limit = 8): Collection
    {
        return SalesInvoice::query()
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
                'creator',
                'updater',
            ])
            ->orderByDesc('invoice_date')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * @return array{labels: list<string>, totals_paise: list<int>}
     */
    public function salesLastSevenDays(): array
    {
        $start = now()->startOfDay()->subDays(6);
        $end = now()->startOfDay();

        $totals = SalesInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->whereDate('invoice_date', '>=', $start->toDateString())
            ->whereDate('invoice_date', '<=', $end->toDateString())
            ->selectRaw('invoice_date, SUM(grand_total_paise) as total_paise')
            ->groupBy('invoice_date')
            ->get()
            ->mapWithKeys(fn (SalesInvoice $invoice): array => [
                $this->dateKey($invoice->invoice_date) => (int) $invoice->total_paise,
            ]);

        $labels = [];
        $series = [];

        for ($date = $start->copy(); $date->lte($end); $date->addDay()) {
            $labels[] = $date->format('D j M');
            $series[] = (int) ($totals[$date->toDateString()] ?? 0);
        }

        return [
            'labels' => $labels,
            'totals_paise' => $series,
        ];
    }

    /**
     * @return array{
     *     labels: list<string>,
     *     quantities: list<int>,
     *     revenues_paise: list<int>
     * }
     */
    public function topProducts(int $limit = 5): array
    {
        $rows = SalesInvoiceItem::query()
            ->selectRaw('product_id, MAX(product_name) as product_name, SUM(quantity) as quantity_sold, SUM(line_total_paise) as revenue_paise')
            ->whereHas('salesInvoice', function ($query): void {
                $query->where('status', DocumentStatus::Posted)
                    ->whereDate('invoice_date', '>=', now()->startOfMonth()->toDateString())
                    ->whereDate('invoice_date', '<=', now()->endOfMonth()->toDateString());
            })
            ->groupBy('product_id')
            ->orderByDesc('quantity_sold')
            ->orderBy('product_id')
            ->limit($limit)
            ->get();

        return [
            'labels' => $rows->map(fn (SalesInvoiceItem $item): string => (string) $item->product_name)->all(),
            'quantities' => $rows->map(fn (SalesInvoiceItem $item): int => (int) $item->quantity_sold)->all(),
            'revenues_paise' => $rows->map(fn (SalesInvoiceItem $item): int => (int) $item->revenue_paise)->all(),
        ];
    }

    private function postedSalesTotal(string $fromDate, string $toDate): int
    {
        return (int) SalesInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->whereDate('invoice_date', '>=', $fromDate)
            ->whereDate('invoice_date', '<=', $toDate)
            ->sum('grand_total_paise');
    }

    private function postedPurchasesTotal(string $fromDate, string $toDate): int
    {
        return (int) PurchaseInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->whereDate('invoice_date', '>=', $fromDate)
            ->whereDate('invoice_date', '<=', $toDate)
            ->sum('grand_total_paise');
    }

    private function overdueInvoiceCount(string $today): int
    {
        $sales = SalesInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->whereRaw('grand_total_paise - credited_paise - paid_paise > 0')
            ->count();

        $purchases = PurchaseInvoice::query()
            ->where('status', DocumentStatus::Posted)
            ->whereNotNull('due_date')
            ->whereDate('due_date', '<', $today)
            ->whereRaw('grand_total_paise - debited_paise - paid_paise > 0')
            ->count();

        return $sales + $purchases;
    }

    private function dateKey(mixed $value): string
    {
        if ($value instanceof CarbonInterface) {
            return $value->toDateString();
        }

        return Carbon::parse((string) $value)->toDateString();
    }
}
