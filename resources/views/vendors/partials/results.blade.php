@php
    $columns = [
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'email', 'label' => 'Email', 'sortable' => true],
        ['key' => 'phone', 'label' => 'Phone', 'sortable' => true],
        ['key' => 'gstin', 'label' => 'GSTIN', 'sortable' => true],
    ];
@endphp

<x-data-table
    :paginator="$vendors"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('vendors.index')"
    empty-title="No vendors found"
    empty-message="No vendors match the current search."
>
    @foreach ($vendors as $vendor)
        @php
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($vendor->name, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($vendors->firstItem() ?? 1) + $loop->index }}</td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <a href="{{ route('vendors.show', $vendor) }}" class="max-w-40 truncate font-medium text-teal-700 hover:text-teal-800">
                        {{ $vendor->name }}
                    </a>
                </div>
            </td>
            <td class="px-4 py-3">{{ $vendor->email ?: '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $vendor->phone ?: '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $vendor->gstin ?: '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'vendor-actions-'.$vendor->id" :label="'Actions for '.$vendor->name">
                    <x-action-menu.item :href="route('vendors.show', $vendor)" icon="view">View</x-action-menu.item>
                    @can('update', $vendor)
                        <x-action-menu.item :href="route('vendors.edit', $vendor)" icon="edit">Edit</x-action-menu.item>
                    @endcan
                    @can('delete', $vendor)
                        <x-action-menu.divider />
                        <x-action-menu.item
                            icon="delete"
                            :danger="true"
                            data-modal-open="confirm-delete"
                            data-delete-url="{{ route('vendors.destroy', $vendor) }}"
                            data-delete-name="{{ $vendor->name }}"
                        >Delete</x-action-menu.item>
                    @endcan
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
