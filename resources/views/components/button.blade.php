@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
])

@php
    $classes = match ($variant) {
        'secondary' => 'border border-slate-300 bg-white text-slate-800 hover:bg-slate-50',
        'danger' => 'border border-transparent bg-red-600 text-white hover:bg-red-700',
        default => 'border border-transparent bg-teal-600 text-white hover:bg-teal-700',
    };
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->merge(['class' => 'inline-flex items-center justify-center rounded-md px-3 py-2 text-sm font-medium outline-none transition focus:ring-2 focus:ring-teal-500/30 focus:ring-offset-2 '.$classes]) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" {{ $attributes->merge(['class' => 'inline-flex items-center justify-center rounded-md px-3 py-2 text-sm font-medium outline-none transition focus:ring-2 focus:ring-teal-500/30 focus:ring-offset-2 disabled:cursor-not-allowed disabled:opacity-50 '.$classes]) }}>
        {{ $slot }}
    </button>
@endif
