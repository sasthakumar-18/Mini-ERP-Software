@extends('layouts.app')

@section('title', 'Dashboard')

@section('content')
    <div
        id="dashboard-page"
        class="flex min-w-0 flex-col gap-4"
        data-sales-chart-url="{{ route('dashboard.charts.sales') }}"
        data-top-products-chart-url="{{ route('dashboard.charts.top-products') }}"
    >
        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-4">
            <x-card title="Today's sales">
                <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$summary['today_sales_paise']" /></p>
                <p class="mt-1 text-sm text-slate-500">Posted sales invoices</p>
            </x-card>
            <x-card title="This month's sales">
                <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$summary['month_sales_paise']" /></p>
                <p class="mt-1 text-sm text-slate-500">Posted sales invoices</p>
            </x-card>
            <x-card title="This month's purchases">
                <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$summary['month_purchases_paise']" /></p>
                <p class="mt-1 text-sm text-slate-500">Posted purchase invoices</p>
            </x-card>
            <x-card title="Low stock">
                <p class="text-2xl font-semibold text-slate-900">{{ $summary['low_stock_count'] }}</p>
                <p class="mt-1 text-sm text-slate-500">Active products at or below reorder level</p>
            </x-card>
        </div>

        <div class="grid gap-4 md:grid-cols-3">
            <x-card title="Total receivable">
                <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$summary['total_receivable_paise']" /></p>
                <p class="mt-1 text-sm text-slate-500">Posted sales invoices still unpaid</p>
            </x-card>
            <x-card title="Total payable">
                <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$summary['total_payable_paise']" /></p>
                <p class="mt-1 text-sm text-slate-500">Posted purchase invoices still unpaid</p>
            </x-card>
            <x-card title="Overdue">
                <p class="text-2xl font-semibold text-slate-900">{{ $summary['overdue_count'] }}</p>
                <p class="mt-1 text-sm text-slate-500">Posted invoices past due with a balance</p>
            </x-card>
        </div>

        <div class="grid min-w-0 gap-4 xl:grid-cols-2">
            <x-card title="Sales last 7 days" class="min-w-0">
                <div class="relative h-72">
                    <canvas id="sales-chart" aria-label="Sales last 7 days"></canvas>
                </div>
                <p id="sales-chart-status" class="mt-2 text-sm text-slate-500">Loading chart…</p>
            </x-card>
            <x-card title="Top 5 products this month" class="min-w-0">
                <div class="relative h-72">
                    <canvas id="top-products-chart" aria-label="Top 5 products this month"></canvas>
                </div>
                <p id="top-products-chart-status" class="mt-2 text-sm text-slate-500">Loading chart…</p>
            </x-card>
        </div>

        <div class="grid min-w-0 gap-4 xl:grid-cols-[minmax(0,20rem)_minmax(0,1fr)]">
            <x-card title="Low stock" class="min-w-0">
                <x-slot:actions>
                    @can('create', \App\Models\PurchaseInvoice::class)
                        <x-button href="{{ route('purchases.invoices.create') }}">Create Purchase</x-button>
                    @endcan
                </x-slot:actions>

                <ul class="flex flex-col gap-3">
                    @forelse ($lowStockProducts as $product)
                        <li class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-medium text-slate-900">{{ $product->name }}</p>
                                <p class="text-xs text-slate-500">{{ $product->code }} · {{ $product->stock_on_hand }} on hand</p>
                            </div>
                            <x-status-badge status="low stock">Low Stock</x-status-badge>
                        </li>
                    @empty
                        <li class="text-sm text-slate-500">No low-stock products.</li>
                    @endforelse
                </ul>

                @if ($summary['low_stock_count'] > $lowStockProducts->count())
                    <a href="{{ route('inventory.index', ['low_stock' => 1]) }}" class="mt-3 inline-block text-sm font-medium text-teal-700 hover:underline">View all low-stock products</a>
                @endif
            </x-card>

            <x-card title="Recent invoices" class="min-w-0">
                <x-slot:actions>
                    <x-button href="{{ route('sales.invoices.index') }}" variant="secondary">View all</x-button>
                </x-slot:actions>

                <x-table>
                    <x-slot:head>
                        <tr>
                            <th class="px-4 py-3">Invoice</th>
                            <th class="px-4 py-3">Date</th>
                            <th class="px-4 py-3">Customer</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Grand total</th>
                            <th class="px-4 py-3">Created by</th>
                            <th class="px-4 py-3">Updated by</th>
                            <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                        </tr>
                    </x-slot:head>

                    @forelse ($recentInvoices as $invoice)
                        <tr>
                            <td class="px-4 py-3 font-medium text-slate-900">{{ $invoice->invoice_number }}</td>
                            <td class="px-4 py-3">{{ $invoice->invoice_date?->toDateString() }}</td>
                            <td class="px-4 py-3">{{ $invoice->customer?->name }}</td>
                            <td class="px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
                            <td class="px-4 py-3"><x-money :paise="$invoice->grand_total_paise" /></td>
                            <x-audit-cell :user="$invoice->creator" :at="$invoice->created_at" />
                            <x-audit-cell :user="$invoice->updater" :at="$invoice->updated_at" />
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('sales.invoices.show', $invoice) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-6 text-center text-slate-500">No invoices yet.</td>
                        </tr>
                    @endforelse
                </x-table>
            </x-card>
        </div>
    </div>
@endsection
