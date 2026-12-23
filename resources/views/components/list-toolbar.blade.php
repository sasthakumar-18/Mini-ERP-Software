@props([
    'config' => [],
])

@php
    $title = $config['title'] ?? '';
    $action = $config['action'] ?? url()->current();
    $resetUrl = $config['reset_url'] ?? $action;
    $exportUrl = $config['export_url'] ?? null;
    $search = $config['search'] ?? [];
    $dateRange = $config['date_range'] ?? [];
    $filters = $config['filters'] ?? [];
    $activeFilterCount = (int) ($config['active_filter_count'] ?? 0);
    $drawerId = $config['drawer_id'] ?? 'list-filter-drawer';
    $defaultRange = $dateRange['default'] ?? \App\Support\DateRangePreset::THIS_MONTH;
    $range = $dateRange['range'] ?? $defaultRange;
    $fromDate = $dateRange['from'] ?? '';
    $toDate = $dateRange['to'] ?? '';
    $rangeLabels = $dateRange['labels'] ?? \App\Support\DateRangePreset::labels();
@endphp

<div
    {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}
    data-list-toolbar
    data-list-action="{{ $action }}"
    data-list-reset-url="{{ $resetUrl }}"
    data-list-export-url="{{ $exportUrl }}"
>
    <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
        <div class="flex min-w-0 flex-col gap-3 sm:flex-row sm:items-center">
            @if ($title !== '')
                <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
            @endif

            @if ($dateRange !== [])
                <div class="relative" data-date-range>
                    <input type="hidden" name="{{ $dateRange['range_name'] ?? 'range' }}" value="{{ $range }}" data-list-filter data-date-range-preset>
                    <input type="hidden" name="{{ $dateRange['from_name'] ?? 'from_date' }}" value="{{ $fromDate }}" data-list-filter data-date-range-from>
                    <input type="hidden" name="{{ $dateRange['to_name'] ?? 'to_date' }}" value="{{ $toDate }}" data-list-filter data-date-range-to>

                    <button
                        type="button"
                        class="inline-flex min-w-56 items-center justify-between gap-3 rounded-md border border-slate-300 bg-white px-3 py-2 text-left shadow-sm hover:bg-slate-50 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/20"
                        data-date-range-toggle
                        aria-haspopup="dialog"
                        aria-expanded="false"
                    >
                        <span>
                            <span class="block text-[11px] font-semibold uppercase tracking-wide text-slate-500" data-date-range-label>
                                {{ $rangeLabels[$range] ?? ($rangeLabels[$defaultRange] ?? 'This Month') }}
                            </span>
                            <span class="block text-sm font-medium text-slate-900" data-date-range-display>
                                {{ \App\Support\DateRangePreset::displayRange($fromDate, $toDate) }}
                            </span>
                        </span>
                        <svg class="h-5 w-5 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7.5 3.75v2.25M16.5 3.75v2.25M4.5 8.25h15M6 5.25h12A1.5 1.5 0 0 1 19.5 6.75v12A1.5 1.5 0 0 1 18 20.25H6A1.5 1.5 0 0 1 4.5 18.75v-12A1.5 1.5 0 0 1 6 5.25Z" />
                        </svg>
                    </button>

                    <div
                        class="absolute left-0 z-30 mt-2 hidden w-72 rounded-md border border-slate-200 bg-white p-2 shadow-lg"
                        data-date-range-menu
                    >
                        @foreach ($rangeLabels as $preset => $label)
                            <button
                                type="button"
                                class="flex w-full rounded-md px-3 py-2 text-left text-sm font-medium outline-none focus:ring-2 focus:ring-inset focus:ring-teal-500/20 {{ $range === $preset ? 'bg-teal-50 text-teal-800' : 'text-slate-700 hover:bg-slate-50' }}"
                                data-date-range-option="{{ $preset }}"
                            >
                                {{ $label }}
                            </button>
                        @endforeach

                        <div class="mt-2 hidden grid-cols-2 gap-2 border-t border-slate-200 pt-2" data-date-range-custom>
                            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                From
                                <input type="date" value="{{ $fromDate }}" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-900 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" data-date-range-custom-from>
                            </label>
                            <label class="flex flex-col gap-1 text-xs font-medium text-slate-600">
                                To
                                <input type="date" value="{{ $toDate }}" class="rounded-md border border-slate-300 px-2 py-1.5 text-sm text-slate-900 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" data-date-range-custom-to>
                            </label>
                            <div class="col-span-2 flex justify-end">
                                <x-button type="button" data-date-range-custom-apply>Apply</x-button>
                            </div>
                        </div>
                    </div>
                </div>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($search !== [])
                <div class="relative min-w-56 flex-1 sm:flex-none">
                    <span class="pointer-events-none absolute inset-y-0 left-0 flex items-center pl-3 text-slate-400">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M10.5 18a7.5 7.5 0 1 1 0-15 7.5 7.5 0 0 1 0 15Z" />
                        </svg>
                    </span>
                    <input
                        type="text"
                        name="{{ $search['name'] ?? 'q' }}"
                        value="{{ $search['value'] ?? '' }}"
                        placeholder="{{ $search['placeholder'] ?? 'Search' }}"
                        class="w-full rounded-md border border-slate-300 bg-white py-2 pl-9 pr-9 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                        data-list-filter
                        data-list-search
                        autocomplete="off"
                    >
                    <button
                        type="button"
                        class="absolute inset-y-0 right-0 flex items-center rounded-md pr-3 text-slate-400 outline-none hover:text-slate-700 focus:ring-2 focus:ring-teal-500/20 {{ filled($search['value'] ?? '') ? '' : 'hidden' }}"
                        data-list-search-clear
                        aria-label="Clear search"
                    >
                        ✕
                    </button>
                </div>
            @endif

            <x-button type="button" variant="secondary" data-list-reset>Reset</x-button>

            @if ($filters !== [])
                <button
                    type="button"
                    class="relative inline-flex items-center justify-center rounded-md border border-slate-300 bg-white px-3 py-2 text-sm font-medium text-slate-800 outline-none transition hover:bg-slate-50 focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                    data-filter-drawer-open="{{ $drawerId }}"
                >
                    Filter
                    <span
                        class="absolute -right-1.5 -top-1.5 h-5 min-w-5 items-center justify-center rounded-full bg-red-600 px-1 text-[11px] font-semibold text-white {{ $activeFilterCount > 0 ? 'flex' : 'hidden' }}"
                        data-filter-count
                    >{{ $activeFilterCount }}</span>
                </button>
            @endif

            @if ($exportUrl)
                <x-button href="{{ $exportUrl }}" variant="secondary" data-list-export>Export CSV</x-button>
            @endif

            {{ $slot }}
        </div>
    </div>

    @if ($filters !== [])
        <x-filter-drawer :id="$drawerId" :filters="$filters" />
    @endif
</div>
