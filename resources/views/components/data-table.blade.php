@props([
    'paginator',
    'columns' => [],
    'sort' => null,
    'direction' => 'desc',
    'perPage' => 25,
    'perPageOptions' => [10, 25, 50, 100],
    'selectable' => false,
    'showIndex' => true,
    'clearUrl' => null,
    'exportSelectedUrl' => null,
    'emptyTitle' => 'No records found',
    'emptyMessage' => 'Try a different search or clear the filters to see more results.',
])

@php
    $queryWithoutPage = request()->except('page');
    $sortUrl = function (string $column) use ($sort, $direction, $queryWithoutPage): string {
        $nextDirection = ($sort === $column && $direction === 'asc') ? 'desc' : 'asc';

        return request()->url().'?'.http_build_query(array_merge($queryWithoutPage, [
            'sort' => $column,
            'direction' => $nextDirection,
        ]));
    };
    $columnCount = count($columns) + ($selectable ? 1 : 0) + ($showIndex ? 1 : 0) + 1;
    $currentPage = $paginator->currentPage();
    $lastPage = max(1, $paginator->lastPage());
    $pageStart = max(1, $currentPage - 2);
    $pageEnd = min($lastPage, $currentPage + 2);
@endphp

<div
    {{ $attributes->merge(['class' => 'flex flex-col gap-3']) }}
    data-list-results
    data-data-table
    data-export-selected-url="{{ $exportSelectedUrl }}"
>
    <input type="hidden" name="sort" value="{{ $sort }}" data-list-filter>
    <input type="hidden" name="direction" value="{{ $direction }}" data-list-filter>
    @if ($paginator->total() === 0)
        <input type="hidden" name="per_page" value="{{ $perPage }}" data-list-filter>
    @endif

    @if ($selectable)
        <div class="hidden justify-between gap-3 rounded-md border border-teal-200 bg-teal-50 px-3 py-2 text-sm text-teal-900" data-bulk-bar>
            <span data-bulk-count>0 selected</span>
            @if ($exportSelectedUrl)
                <x-button href="{{ $exportSelectedUrl }}" variant="secondary" data-bulk-export>Export selected</x-button>
            @endif
        </div>
    @endif

    @if ($paginator->total() === 0)
        <div class="flex flex-col items-center gap-3 rounded-lg border border-dashed border-slate-300 bg-slate-50 px-6 py-12 text-center">
            <span class="inline-flex h-12 w-12 items-center justify-center rounded-full bg-white text-slate-400 shadow-sm">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4.5 7.5h15M4.5 12h10.5M4.5 16.5h7.5M19.5 15.75a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                </svg>
            </span>
            <div class="flex flex-col gap-1">
                <p class="text-sm font-semibold text-slate-900">{{ $emptyTitle }}</p>
                <p class="text-sm text-slate-500">{{ $emptyMessage }}</p>
            </div>
            @if ($clearUrl)
                <x-button :href="$clearUrl" variant="secondary" data-list-reset>Clear filters</x-button>
            @endif
        </div>
    @else
        <div class="w-full min-w-0 max-w-full overflow-hidden rounded-lg border border-slate-200 bg-white">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            @if ($selectable)
                                <th class="w-10 whitespace-nowrap px-4 py-3">
                                    <input type="checkbox" class="h-4 w-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500" data-select-all aria-label="Select all rows on this page">
                                </th>
                            @endif
                            @if ($showIndex)
                                <th class="whitespace-nowrap px-4 py-3">S.NO</th>
                            @endif
                            @foreach ($columns as $column)
                                @php
                                    $align = ($column['align'] ?? 'left') === 'right' ? 'text-right' : 'text-left';
                                    $isSorted = ($column['sortable'] ?? false) && $sort === ($column['key'] ?? null);
                                @endphp
                                <th class="whitespace-nowrap px-4 py-3 {{ $align }}" @if ($isSorted) aria-sort="{{ $direction === 'asc' ? 'ascending' : 'descending' }}" @endif>
                                    @if ($column['sortable'] ?? false)
                                        <a href="{{ $sortUrl($column['key']) }}" class="inline-flex items-center gap-1 rounded-sm outline-none hover:text-slate-800 focus:ring-2 focus:ring-teal-500/20" data-list-link>
                                            <span>{{ $column['label'] }}</span>
                                            <span class="inline-flex flex-col leading-none" aria-hidden="true">
                                                <svg class="h-2.5 w-2.5 {{ $isSorted && $direction === 'asc' ? 'text-teal-700' : 'text-slate-300' }}" viewBox="0 0 12 12" fill="currentColor">
                                                    <path d="M6 2.25 10.5 8.25H1.5L6 2.25Z" />
                                                </svg>
                                                <svg class="h-2.5 w-2.5 {{ $isSorted && $direction === 'desc' ? 'text-teal-700' : 'text-slate-300' }}" viewBox="0 0 12 12" fill="currentColor">
                                                    <path d="M6 9.75 1.5 3.75h9L6 9.75Z" />
                                                </svg>
                                            </span>
                                        </a>
                                    @else
                                        {{ $column['label'] }}
                                    @endif
                                </th>
                            @endforeach
                            <th class="whitespace-nowrap px-4 py-3 text-right"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        {{ $slot }}
                    </tbody>
                    @isset($summary)
                        <tfoot class="bg-slate-50 text-sm font-semibold text-slate-900">
                            {{ $summary }}
                        </tfoot>
                    @endisset
                </table>
            </div>

            <div class="flex flex-col gap-3 border-t border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600 sm:flex-row sm:items-center sm:justify-between">
                <p>
                    Showing {{ $paginator->count() }} of {{ $paginator->total() }} entries
                </p>
                <div class="flex flex-wrap items-center gap-3">
                    <label class="flex items-center gap-2">
                        <span class="sr-only">Rows per page</span>
                        <select name="per_page" class="rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" data-list-filter data-list-per-page>
                            @foreach ($perPageOptions as $option)
                                <option value="{{ $option }}" @selected((int) $perPage === (int) $option)>{{ $option }}</option>
                            @endforeach
                        </select>
                    </label>
                    <nav class="flex items-center gap-1" aria-label="Pagination">
                        @if ($paginator->onFirstPage())
                            <span class="rounded-md border border-slate-200 px-2.5 py-1 text-slate-400">Previous</span>
                        @else
                            <a href="{{ $paginator->previousPageUrl() }}" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-slate-700 outline-none hover:bg-slate-100 focus:ring-2 focus:ring-teal-500/20" data-list-link>Previous</a>
                        @endif

                        @for ($page = $pageStart; $page <= $pageEnd; $page++)
                            @if ($page === $currentPage)
                                <span class="rounded-md bg-teal-600 px-2.5 py-1 font-medium text-white">{{ $page }}</span>
                            @else
                                <a href="{{ $paginator->url($page) }}" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-slate-700 outline-none hover:bg-slate-100 focus:ring-2 focus:ring-teal-500/20" data-list-link>{{ $page }}</a>
                            @endif
                        @endfor

                        @if ($paginator->hasMorePages())
                            <a href="{{ $paginator->nextPageUrl() }}" class="rounded-md border border-slate-300 bg-white px-2.5 py-1 text-slate-700 outline-none hover:bg-slate-100 focus:ring-2 focus:ring-teal-500/20" data-list-link>Next</a>
                        @else
                            <span class="rounded-md border border-slate-200 px-2.5 py-1 text-slate-400">Next</span>
                        @endif
                    </nav>
                </div>
            </div>
        </div>
    @endif
</div>
