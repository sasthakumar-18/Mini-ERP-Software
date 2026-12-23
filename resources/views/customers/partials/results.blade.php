@php
    $columns = [
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'email', 'label' => 'Email', 'sortable' => true],
        ['key' => 'phone', 'label' => 'Phone', 'sortable' => true],
    ];
@endphp

<x-data-table
    :paginator="$customers"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('customers.index')"
    empty-title="No customers found"
    empty-message="No customers match the current search."
>
    @foreach ($customers as $customer)
        @php
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($customer->name, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($customers->firstItem() ?? 1) + $loop->index }}</td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <a href="{{ route('customers.show', $customer) }}" class="max-w-40 truncate font-medium text-teal-700 hover:text-teal-800">
                        {{ $customer->name }}
                    </a>
                </div>
            </td>
            <td class="px-4 py-3">{{ $customer->email }}</td>
            <td class="whitespace-nowrap px-4 py-3">{{ $customer->phone ?: '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'customer-actions-'.$customer->id" :label="'Actions for '.$customer->name">
                    <x-action-menu.item :href="route('customers.show', $customer)" icon="view">View</x-action-menu.item>
                    @can('update', $customer)
                        <x-action-menu.item :href="route('customers.edit', $customer)" icon="edit">Edit</x-action-menu.item>
                    @endcan
                    @can('delete', $customer)
                        <x-action-menu.divider />
                        <x-action-menu.item
                            icon="delete"
                            :danger="true"
                            data-modal-open="confirm-delete"
                            data-delete-url="{{ route('customers.destroy', $customer) }}"
                            data-delete-name="{{ $customer->name }}"
                        >Delete</x-action-menu.item>
                    @endcan
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
