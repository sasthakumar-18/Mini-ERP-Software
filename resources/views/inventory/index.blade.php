@extends('layouts.app')

@section('title', 'Inventory')

@section('content')
    <x-card title="Inventory">
        <x-slot:actions>
            @can('viewLedger', \App\Models\Product::class)
                <x-button href="{{ route('inventory.ledger') }}" variant="secondary">Stock ledger</x-button>
            @endcan
            @can('adjust', \App\Models\Product::class)
                <x-button href="{{ route('inventory.adjustments.create') }}">Adjust stock</x-button>
            @endcan
        </x-slot:actions>

        <form method="GET" action="{{ route('inventory.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <div class="min-w-0 flex-1">
                <x-input label="Search" name="q" type="search" :value="$search" placeholder="Search by name or code" />
            </div>
            <label class="flex items-center gap-2 pb-2 text-sm text-slate-700">
                <input
                    type="checkbox"
                    name="low_stock"
                    value="1"
                    class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                    @checked($lowStockOnly)
                >
                Low stock only
            </label>
            <x-button type="submit" variant="secondary">Filter</x-button>
            <x-button href="{{ route('inventory.index') }}" variant="secondary">Reset</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Stock on hand</th>
                    <th class="px-4 py-3">Reorder level</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Created by</th>
                    <th class="px-4 py-3">Updated by</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($products as $product)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $product->code }}</td>
                    <td class="px-4 py-3">{{ $product->name }}</td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span>{{ $product->stock_on_hand }}</span>
                            @if ($product->isLowStock())
                                <x-status-badge status="low stock">Low Stock</x-status-badge>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3">{{ $product->reorder_level ?? 'Global threshold' }}</td>
                    <td class="px-4 py-3">
                        <x-status-badge :status="$product->is_active ? 'active' : 'inactive'" />
                    </td>
                    <x-audit-cell :user="$product->creator" :at="$product->created_at" />
                    <x-audit-cell :user="$product->updater" :at="$product->updated_at" />
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            @can('viewLedger', \App\Models\Product::class)
                                <a href="{{ route('inventory.ledger', ['product_id' => $product->id]) }}" class="text-sm font-medium text-teal-700 hover:underline">Ledger</a>
                            @endcan
                            @can('view', $product)
                                <a href="{{ route('products.show', $product) }}" class="text-sm font-medium text-slate-700 hover:underline">View</a>
                            @endcan
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="8" class="px-4 py-6 text-center text-slate-500">No products found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$products" />
    </x-card>
@endsection
