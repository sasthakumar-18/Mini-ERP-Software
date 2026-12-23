@extends('layouts.app')

@section('title', 'Stock ledger')

@section('content')
    <x-card title="Stock ledger">
        <x-slot:actions>
            <x-button href="{{ route('inventory.index') }}" variant="secondary">Inventory</x-button>
            <x-button href="{{ route('inventory.adjustments.create') }}">Adjust stock</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('inventory.ledger') }}" class="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-5">
            <x-select label="Product" name="product_id" :options="$productOptions" :value="$productId" placeholder="All products" />
            <x-input label="From date" name="from_date" type="date" :value="$fromDate" />
            <x-input label="To date" name="to_date" type="date" :value="$toDate" />
            <x-select label="Movement type" name="type" :options="$typeOptions" :value="$type" placeholder="All types" />
            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">Filter</x-button>
                <x-button href="{{ route('inventory.ledger') }}" variant="secondary">Reset</x-button>
            </div>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Quantity change</th>
                    <th class="px-4 py-3">Stock after</th>
                    <th class="px-4 py-3">Source</th>
                    <th class="px-4 py-3">Reason</th>
                </tr>
            </x-slot:head>

            @forelse ($movements as $movement)
                <tr>
                    <td class="px-4 py-3">{{ $movement->created_at?->toDayDateTimeString() }}</td>
                    <td class="px-4 py-3">
                        <p class="font-medium text-slate-900">{{ $movement->product?->name }}</p>
                        <p class="text-xs text-slate-500">{{ $movement->product?->code }}</p>
                    </td>
                    <td class="px-4 py-3"><x-status-badge :status="$movement->type" /></td>
                    <td class="px-4 py-3 font-medium {{ $movement->quantity_change < 0 ? 'text-red-700' : 'text-emerald-700' }}">
                        {{ $movement->quantity_change > 0 ? '+' : '' }}{{ $movement->quantity_change }}
                    </td>
                    <td class="px-4 py-3">{{ $movement->stock_after }}</td>
                    <td class="px-4 py-3">
                        @if ($movement->sourceUrl())
                            <a href="{{ $movement->sourceUrl() }}" class="text-sm font-medium text-teal-700 hover:underline">{{ $movement->sourceLabel() }}</a>
                        @elseif ($movement->sourceLabel())
                            {{ $movement->sourceLabel() }}
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-4 py-3">{{ $movement->reason ?: '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No stock movements found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$movements" />
    </x-card>
@endsection
