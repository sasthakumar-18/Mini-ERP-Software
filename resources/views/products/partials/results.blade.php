@php
    $columns = [
        ['key' => 'code', 'label' => 'Code', 'sortable' => true],
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'unit_price', 'label' => 'Price', 'sortable' => true, 'align' => 'right'],
        ['key' => 'stock_on_hand', 'label' => 'Stock on hand', 'sortable' => true, 'align' => 'right'],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
    ];
@endphp

<x-data-table
    :paginator="$products"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('products.index')"
    empty-title="No products found"
    empty-message="No products match the current search or filters."
>
    @foreach ($products as $product)
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($products->firstItem() ?? 1) + $loop->index }}</td>
            <td class="whitespace-nowrap px-4 py-3 font-medium text-slate-900">{{ $product->code }}</td>
            <td class="px-4 py-3">
                <a href="{{ route('products.show', $product) }}" class="font-medium text-teal-700 hover:text-teal-800">
                    {{ $product->name }}
                </a>
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right"><x-money :paise="$product->unit_price_paise" /></td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <div class="flex items-center justify-end gap-2">
                    <span>{{ $product->stock_on_hand }}</span>
                    @if ($product->isLowStock())
                        <x-status-badge status="low stock">Low Stock</x-status-badge>
                    @endif
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3">
                <x-status-badge :status="$product->is_active ? 'active' : 'inactive'" />
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'product-actions-'.$product->id" :label="'Actions for '.$product->name">
                    <x-action-menu.item :href="route('products.show', $product)" icon="view">View</x-action-menu.item>
                    @can('update', $product)
                        <x-action-menu.item :href="route('products.edit', $product)" icon="edit">Edit</x-action-menu.item>
                    @endcan
                    @can('delete', $product)
                        <x-action-menu.divider />
                        <x-action-menu.item
                            icon="delete"
                            :danger="true"
                            data-modal-open="confirm-delete"
                            data-delete-url="{{ route('products.destroy', $product) }}"
                            data-delete-name="{{ $product->name }}"
                        >Delete</x-action-menu.item>
                    @endcan
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
