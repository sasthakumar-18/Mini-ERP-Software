@props([
    'href' => null,
    'icon' => null,
    'danger' => false,
    'disabled' => false,
    'extra' => [],
])

@php
    $classes = $disabled
        ? 'cursor-not-allowed text-slate-400'
        : ($danger
            ? 'text-red-600 hover:bg-red-50 focus:bg-red-50'
            : 'text-slate-700 hover:bg-slate-50 focus:bg-slate-50');
    $itemClass = 'flex w-full items-center gap-2 px-3 py-2 text-left text-sm font-medium outline-none focus:ring-2 focus:ring-inset focus:ring-teal-500/20 '.$classes;
@endphp

@if ($disabled)
    <span
        role="menuitem"
        tabindex="-1"
        aria-disabled="true"
        {{ $attributes->merge($extra)->merge(['class' => $itemClass]) }}
    >
        @if ($icon)
            <x-action-menu.icon :name="$icon" class="text-slate-400" />
        @endif
        <span>{{ $slot }}</span>
    </span>
@elseif ($href)
    <a
        href="{{ $href }}"
        role="menuitem"
        tabindex="-1"
        {{ $attributes->merge($extra)->merge(['class' => $itemClass]) }}
    >
        @if ($icon)
            <x-action-menu.icon :name="$icon" class="{{ $danger ? 'text-red-600' : 'text-slate-500' }}" />
        @endif
        <span>{{ $slot }}</span>
    </a>
@else
    <button
        type="button"
        role="menuitem"
        tabindex="-1"
        {{ $attributes->merge($extra)->merge(['class' => $itemClass]) }}
    >
        @if ($icon)
            <x-action-menu.icon :name="$icon" class="{{ $danger ? 'text-red-600' : 'text-slate-500' }}" />
        @endif
        <span>{{ $slot }}</span>
    </button>
@endif
