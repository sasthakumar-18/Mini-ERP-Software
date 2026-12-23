@extends('layouts.app')

@section('title', 'Vendor outstanding')

@section('content')
    <x-card title="Vendor outstanding">
        <x-slot:actions>
            <x-button href="{{ route('reports.index') }}" variant="secondary">All reports</x-button>
            <x-button href="{{ route('reports.vendor-outstanding.export', $exportQuery) }}" variant="secondary">Export CSV</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('reports.vendor-outstanding') }}" class="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <x-input label="Search" name="q" type="search" :value="$filters['q'] ?? ''" placeholder="Vendor name or email" />
            <x-select
                label="Vendor"
                name="vendor_id"
                :options="$vendors->mapWithKeys(fn ($vendor) => [$vendor->id => $vendor->name])"
                :value="$filters['vendor_id'] ?? ''"
                placeholder="All vendors"
            />
            <label class="flex items-center gap-2 pb-2 text-sm text-slate-700 xl:mt-6">
                <input
                    type="checkbox"
                    name="include_settled"
                    value="1"
                    class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                    @checked($filters['include_settled'] ?? false)
                >
                Include settled vendors
            </label>
            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">Filter</x-button>
                <x-button href="{{ route('reports.vendor-outstanding') }}" variant="secondary">Reset</x-button>
            </div>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Vendor</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Invoices</th>
                    <th class="px-4 py-3">Invoiced</th>
                    <th class="px-4 py-3">Paid</th>
                    <th class="px-4 py-3">Debited</th>
                    <th class="px-4 py-3">Outstanding</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $row['name'] }}</td>
                    <td class="px-4 py-3">{{ $row['email'] }}</td>
                    <td class="px-4 py-3">{{ $row['invoice_count'] }}</td>
                    <td class="px-4 py-3"><x-money :paise="$row['invoiced_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['paid_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['credited_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['outstanding_paise']" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No outstanding vendor balances.</td>
                </tr>
            @endforelse

            <x-slot:foot>
                <tr>
                    <td class="px-4 py-3" colspan="2">Totals ({{ $totals['count'] }} vendors)</td>
                    <td class="px-4 py-3"></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['invoiced_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['paid_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['credited_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['outstanding_paise']" /></td>
                </tr>
            </x-slot:foot>
        </x-table>
    </x-card>
@endsection
