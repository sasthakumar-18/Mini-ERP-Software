@extends('layouts.app')

@section('title', 'Purchase report')

@section('content')
    <x-card title="Purchases by date range">
        <x-slot:actions>
            <x-button href="{{ route('reports.index') }}" variant="secondary">All reports</x-button>
            <x-button href="{{ route('reports.purchases.export', $exportQuery) }}" variant="secondary">Export CSV</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('reports.purchases') }}" class="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-6">
            <div class="xl:col-span-2">
                <x-input label="Search" name="q" type="search" :value="$filters['q'] ?? ''" placeholder="Invoice, vendor, or bill number" />
            </div>
            <x-input label="From date" name="from_date" type="date" :value="$filters['from_date'] ?? ''" />
            <x-input label="To date" name="to_date" type="date" :value="$filters['to_date'] ?? ''" />
            <x-select
                label="Vendor"
                name="vendor_id"
                :options="$vendors->mapWithKeys(fn ($vendor) => [$vendor->id => $vendor->name])"
                :value="$filters['vendor_id'] ?? ''"
                placeholder="All vendors"
            />
            <x-select label="Status" name="status" :options="$statuses" :value="$filters['status'] ?? ''" placeholder="All statuses" />
            <x-select label="Payment" name="payment_status" :options="$paymentStatuses" :value="$filters['payment_status'] ?? ''" placeholder="All payments" />
            <div class="flex items-end gap-2 md:col-span-2 xl:col-span-6">
                <x-button type="submit" variant="secondary">Filter</x-button>
                <x-button href="{{ route('reports.purchases') }}" variant="secondary">Reset</x-button>
            </div>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Vendor bill</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Vendor</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Payment</th>
                    <th class="px-4 py-3">Subtotal</th>
                    <th class="px-4 py-3">Tax</th>
                    <th class="px-4 py-3">Grand total</th>
                    <th class="px-4 py-3">Created by</th>
                    <th class="px-4 py-3">Updated by</th>
                </tr>
            </x-slot:head>

            @forelse ($invoices as $invoice)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">
                        <a href="{{ route('purchases.invoices.show', $invoice) }}" class="text-teal-700 hover:underline">{{ $invoice->invoice_number }}</a>
                    </td>
                    <td class="px-4 py-3">{{ $invoice->vendor_bill_number ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $invoice->invoice_date?->toDateString() }}</td>
                    <td class="px-4 py-3">{{ $invoice->vendor?->name }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->payment_status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->subtotal_paise" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->tax_paise" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->grand_total_paise" /></td>
                    <x-audit-cell :user="$invoice->creator" :at="$invoice->created_at" />
                    <x-audit-cell :user="$invoice->updater" :at="$invoice->updated_at" />
                </tr>
            @empty
                <tr>
                    <td colspan="11" class="px-4 py-6 text-center text-slate-500">No purchases found for these filters.</td>
                </tr>
            @endforelse

            <x-slot:foot>
                <tr>
                    <td class="px-4 py-3" colspan="6">Totals ({{ $totals['count'] }} invoices)</td>
                    <td class="px-4 py-3"><x-money :paise="$totals['subtotal_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['tax_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['grand_total_paise']" /></td>
                    <td class="px-4 py-3"></td>
                    <td class="px-4 py-3"></td>
                </tr>
            </x-slot:foot>
        </x-table>

        <x-pagination :paginator="$invoices" />
    </x-card>
@endsection
