@props([
    'id' => 'list-filter-drawer',
    'filters' => [],
])

<div
    id="{{ $id }}"
    data-filter-drawer
    class="fixed inset-0 z-50 hidden"
    aria-hidden="true"
>
    <div data-filter-drawer-close class="absolute inset-0 bg-slate-900/50"></div>

    <aside
        class="absolute inset-y-0 right-0 flex w-full max-w-md flex-col bg-white shadow-xl"
        role="dialog"
        aria-modal="true"
        aria-labelledby="{{ $id }}-title"
    >
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h2 id="{{ $id }}-title" class="text-sm font-semibold text-slate-900">Filters</h2>
            <button type="button" data-filter-drawer-close class="rounded-md px-2 py-1 text-slate-500 outline-none hover:bg-slate-100 focus:ring-2 focus:ring-teal-500/20" aria-label="Close filters">
                ✕
            </button>
        </div>

        <div class="flex flex-1 flex-col gap-4 overflow-y-auto px-4 py-4">
            @foreach ($filters as $filter)
                @php
                    $type = $filter['type'] ?? 'select';
                @endphp

                @if ($type === 'select')
                    <div data-filter-group>
                        <x-select
                            :label="$filter['label'] ?? null"
                            :name="$filter['name']"
                            :options="$filter['options'] ?? []"
                            :value="$filter['value'] ?? ''"
                            :placeholder="$filter['placeholder'] ?? 'All'"
                            data-list-filter
                        />
                    </div>
                @elseif ($type === 'amount_range')
                    <div class="grid grid-cols-2 gap-3" data-filter-group>
                        <x-input
                            :label="$filter['min_label'] ?? 'Min amount'"
                            :name="$filter['min_name']"
                            type="text"
                            inputmode="decimal"
                            :value="$filter['min_value'] ?? ''"
                            placeholder="0.00"
                            data-list-filter
                        />
                        <x-input
                            :label="$filter['max_label'] ?? 'Max amount'"
                            :name="$filter['max_name']"
                            type="text"
                            inputmode="decimal"
                            :value="$filter['max_value'] ?? ''"
                            placeholder="0.00"
                            data-list-filter
                        />
                    </div>
                @endif
            @endforeach
        </div>

        <div class="flex justify-end gap-2 border-t border-slate-200 px-4 py-3">
            <x-button type="button" variant="secondary" data-filter-drawer-close>Cancel</x-button>
            <x-button type="button" data-filter-drawer-apply>Apply filters</x-button>
        </div>
    </aside>
</div>
