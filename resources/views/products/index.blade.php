@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <x-card title="Products">
        <x-slot:actions>
            <x-button href="{{ route('products.create') }}">New product</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('products.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row">
            <div class="min-w-0 flex-1">
                <label for="q" class="sr-only">Search products</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search by name or code"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
            </div>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Price</th>
                    <th class="px-4 py-3">Stock on hand</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($products as $product)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $product->code }}</td>
                    <td class="px-4 py-3">{{ $product->name }}</td>
                    <td class="px-4 py-3"><x-money :paise="$product->unit_price_paise" /></td>
                    <td class="px-4 py-3">
                        <div class="flex items-center gap-2">
                            <span>{{ $product->stock_on_hand }}</span>
                            @if ($product->isLowStock())
                                <x-status-badge status="low stock">Low Stock</x-status-badge>
                            @endif
                        </div>
                    </td>
                    <td class="px-4 py-3">
                        <x-status-badge :status="$product->is_active ? 'active' : 'inactive'" />
                    </td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('products.show', $product) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            <a href="{{ route('products.edit', $product) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            <button
                                type="button"
                                class="text-sm font-medium text-red-600 hover:underline"
                                data-modal-open="confirm-delete"
                                data-delete-url="{{ route('products.destroy', $product) }}"
                                data-delete-name="{{ $product->name }}"
                            >Delete</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="px-4 py-6 text-center text-slate-500">No products found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$products" />
    </x-card>

    @include('partials.confirm-delete')
@endsection
