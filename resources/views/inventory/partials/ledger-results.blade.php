@php
    $columns = [
        ['key' => 'created_at', 'label' => 'Date', 'sortable' => true],
        ['key' => 'product_name', 'label' => 'Product', 'sortable' => true],
        ['key' => 'type', 'label' => 'Type', 'sortable' => true],
        ['key' => 'quantity_change', 'label' => 'Quantity change', 'sortable' => true, 'align' => 'right'],
        ['key' => 'stock_after', 'label' => 'Stock after', 'sortable' => true, 'align' => 'right'],
        ['key' => 'source', 'label' => 'Source'],
        ['key' => 'reason', 'label' => 'Reason'],
        ['key' => 'created_by', 'label' => 'Created by'],
    ];
@endphp

<x-data-table
    :paginator="$movements"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('inventory.ledger')"
    empty-title="No stock movements found"
    empty-message="No stock movements match the current date range or filters."
>
    @foreach ($movements as $movement)
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($movements->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $movement->created_at?->toDayDateTimeString() }}</td>
            <td class="px-4 py-3">
                <p class="font-medium text-slate-900">{{ $movement->product?->name }}</p>
                <p class="text-xs text-slate-500">{{ $movement->product?->code }}</p>
            </td>
            <td class="whitespace-nowrap px-4 py-3"><x-status-badge :status="$movement->type" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right font-medium {{ $movement->quantity_change < 0 ? 'text-red-700' : 'text-emerald-700' }}">
                {{ $movement->quantity_change > 0 ? '+' : '' }}{{ $movement->quantity_change }}
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">{{ $movement->stock_after }}</td>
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
            <x-audit-cell :user="$movement->creator" :at="$movement->created_at" />
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'ledger-actions-'.$movement->id" :label="'Actions for movement '.$movement->id">
                    @if ($movement->product && ! $movement->product->trashed())
                        <x-action-menu.item :href="route('products.show', $movement->product)" icon="view">View product</x-action-menu.item>
                    @endif
                    @if ($movement->sourceUrl())
                        <x-action-menu.item :href="$movement->sourceUrl()" icon="view">View source</x-action-menu.item>
                    @endif
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
