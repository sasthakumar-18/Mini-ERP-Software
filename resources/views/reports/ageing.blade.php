@extends('layouts.app')

@section('title', 'Ageing')

@section('content')
    @php
        $side = $filters['side'] ?? 'receivable';
        $isPayable = $side === 'payable';
    @endphp

    <x-card title="Ageing">
        <x-slot:actions>
            <x-button href="{{ route('reports.index') }}" variant="secondary">All reports</x-button>
            <x-button href="{{ route('reports.ageing.export', $exportQuery) }}" variant="secondary">Export CSV</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('reports.ageing') }}" class="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-4">
            <x-select
                label="Side"
                name="side"
                :options="['receivable' => 'Receivable', 'payable' => 'Payable']"
                :value="$side"
                placeholder=""
            />
            <x-input label="Search" name="q" type="search" :value="$filters['q'] ?? ''" :placeholder="$isPayable ? 'Vendor name or email' : 'Customer name or email'" />
            @if ($isPayable)
                <x-select
                    label="Vendor"
                    name="vendor_id"
                    :options="$vendors->mapWithKeys(fn ($vendor) => [$vendor->id => $vendor->name])"
                    :value="$filters['vendor_id'] ?? ''"
                    placeholder="All vendors"
                />
            @else
                <x-select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($customer) => [$customer->id => $customer->name])"
                    :value="$filters['customer_id'] ?? ''"
                    placeholder="All customers"
                />
            @endif
            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">Filter</x-button>
                <x-button href="{{ route('reports.ageing') }}" variant="secondary">Reset</x-button>
            </div>
        </form>

        <p class="mb-4 text-sm text-slate-500">Age is counted from the due date, or from the invoice date when no due date is set.</p>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">{{ $isPayable ? 'Vendor' : 'Customer' }}</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Invoices</th>
                    <th class="px-4 py-3">0 to 30</th>
                    <th class="px-4 py-3">31 to 60</th>
                    <th class="px-4 py-3">61 to 90</th>
                    <th class="px-4 py-3">Over 90</th>
                    <th class="px-4 py-3">Outstanding</th>
                </tr>
            </x-slot:head>

            @forelse ($rows as $row)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $row['name'] }}</td>
                    <td class="px-4 py-3">{{ $row['email'] }}</td>
                    <td class="px-4 py-3">{{ $row['invoice_count'] }}</td>
                    <td class="px-4 py-3"><x-money :paise="$row['days_0_30_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['days_31_60_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['days_61_90_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['days_over_90_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$row['outstanding_paise']" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="px-4 py-6 text-center text-slate-500">No outstanding balances to age.</td>
                </tr>
            @endforelse

            <x-slot:foot>
                <tr>
                    <td class="px-4 py-3" colspan="2">Totals ({{ $totals['count'] }} {{ $isPayable ? 'vendors' : 'customers' }})</td>
                    <td class="px-4 py-3"></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['days_0_30_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['days_31_60_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['days_61_90_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['days_over_90_paise']" /></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['outstanding_paise']" /></td>
                </tr>
            </x-slot:foot>
        </x-table>
    </x-card>
@endsection
