@php
    $columns = [
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'code', 'label' => 'Code', 'sortable' => true],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
    ];
@endphp

<x-data-table
    :paginator="$companies"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('companies.index')"
    empty-title="No companies found"
    empty-message="No companies match the current search or filters."
>
    @foreach ($companies as $company)
        @php
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($company->name, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($companies->firstItem() ?? 1) + $loop->index }}</td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <a href="{{ route('companies.show', $company) }}" class="max-w-40 truncate font-medium text-teal-700 hover:text-teal-800">
                        {{ $company->name }}
                    </a>
                </div>
            </td>
            <td class="whitespace-nowrap px-4 py-3">{{ $company->code }}</td>
            <td class="whitespace-nowrap px-4 py-3">
                <x-status-badge :status="$company->is_active ? 'active' : 'inactive'" />
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'company-actions-'.$company->id" :label="'Actions for '.$company->name">
                    <x-action-menu.item :href="route('companies.show', $company)" icon="view">View</x-action-menu.item>
                    @can('update', $company)
                        <x-action-menu.item :href="route('companies.edit', $company)" icon="edit">Edit</x-action-menu.item>
                    @endcan
                    @if ($company->is_active)
                        <x-action-menu.item
                            icon="cancel"
                            data-modal-open="confirm-action"
                            data-confirm-url="{{ route('companies.deactivate', $company) }}"
                            data-confirm-message="Deactivate {{ $company->name }}? Users cannot work in this company until it is activated again."
                            data-confirm-label="Deactivate"
                        >Deactivate</x-action-menu.item>
                    @else
                        <x-action-menu.item
                            icon="edit"
                            data-modal-open="confirm-action"
                            data-confirm-url="{{ route('companies.activate', $company) }}"
                            data-confirm-message="Activate {{ $company->name }}?"
                            data-confirm-label="Activate"
                        >Activate</x-action-menu.item>
                    @endif
                    @can('delete', $company)
                        <x-action-menu.divider />
                        <x-action-menu.item
                            icon="delete"
                            :danger="true"
                            data-modal-open="confirm-delete"
                            data-delete-url="{{ route('companies.destroy', $company) }}"
                            data-delete-name="{{ $company->name }}"
                        >Delete</x-action-menu.item>
                    @endcan
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
