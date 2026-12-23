@extends('layouts.app')

@section('title', 'Stock valuation')

@section('content')
    <x-card title="Stock valuation">
        <x-slot:actions>
            <x-button href="{{ route('reports.index') }}" variant="secondary">All reports</x-button>
            <x-button href="{{ route('reports.stock-valuation.export', $exportQuery) }}" variant="secondary">Export CSV</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('reports.stock-valuation') }}" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <x-input label="Search" name="q" type="search" :value="$filters['q'] ?? ''" placeholder="Search by name or code" />
            </div>
            <label class="flex items-center gap-2 pb-2 text-sm text-slate-700">
                <input
                    type="checkbox"
                    name="active_only"
                    value="1"
                    class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                    @checked($filters['active_only'] ?? false)
                >
                Active products only
            </label>
            <x-button type="submit" variant="secondary">Filter</x-button>
            <x-button href="{{ route('reports.stock-valuation') }}" variant="secondary">Reset</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Stock on hand</th>
                    <th class="px-4 py-3">Unit price</th>
                    <th class="px-4 py-3">Valuation</th>
                    <th class="px-4 py-3">Created by</th>
                    <th class="px-4 py-3">Updated by</th>
                </tr>
            </x-slot:head>

            @forelse ($products as $product)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $product->code }}</td>
                    <td class="px-4 py-3">{{ $product->name }}</td>
                    <td class="px-4 py-3">{{ $product->stock_on_hand }}</td>
                    <td class="px-4 py-3"><x-money :paise="$product->unit_price_paise" /></td>
                    <td class="px-4 py-3"><x-money :paise="$product->valuation_paise" /></td>
                    <x-audit-cell :user="$product->creator" :at="$product->created_at" />
                    <x-audit-cell :user="$product->updater" :at="$product->updated_at" />
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No products found for these filters.</td>
                </tr>
            @endforelse

            <x-slot:foot>
                <tr>
                    <td class="px-4 py-3" colspan="2">Totals ({{ $totals['count'] }} products)</td>
                    <td class="px-4 py-3">{{ $totals['stock_on_hand'] }}</td>
                    <td class="px-4 py-3"></td>
                    <td class="px-4 py-3"><x-money :paise="$totals['valuation_paise']" /></td>
                    <td class="px-4 py-3"></td>
                    <td class="px-4 py-3"></td>
                </tr>
            </x-slot:foot>
        </x-table>

        <x-pagination :paginator="$products" />
    </x-card>
@endsection
