@props([
    'items' => [],
    'label' => 'Row actions',
    'id' => null,
])

@php
    $menuId = $id ?: 'action-menu-'.str()->lower(str()->random(8));
@endphp

<div {{ $attributes->merge(['class' => 'flex justify-end']) }} data-action-menu>
    <button
        type="button"
        class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-slate-300 bg-white text-slate-700 shadow-sm transition hover:bg-slate-50 focus:border-teal-500 focus:outline-none focus:ring-2 focus:ring-teal-500/20"
        data-action-menu-trigger
        aria-haspopup="menu"
        aria-expanded="false"
        aria-controls="{{ $menuId }}"
        aria-label="{{ $label }}"
    >
        <svg class="h-4 w-4" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
            <circle cx="8" cy="3" r="1.5" />
            <circle cx="8" cy="8" r="1.5" />
            <circle cx="8" cy="13" r="1.5" />
        </svg>
    </button>

    <div
        id="{{ $menuId }}"
        data-action-menu-panel
        role="menu"
        aria-label="{{ $label }}"
        hidden
        class="fixed z-50 hidden min-w-52 rounded-md border border-slate-200 bg-white py-1 shadow-lg"
    >
        @if ($items !== [])
            @foreach ($items as $item)
                @if (! empty($item['divider']))
                    <x-action-menu.divider />
                @else
                    <x-action-menu.item
                        :href="$item['href'] ?? null"
                        :icon="$item['icon'] ?? null"
                        :danger="(bool) ($item['danger'] ?? false)"
                        :extra="$item['attributes'] ?? []"
                    >
                        {{ $item['label'] ?? '' }}
                    </x-action-menu.item>
                @endif
            @endforeach
        @else
            {{ $slot }}
        @endif
    </div>
</div>
