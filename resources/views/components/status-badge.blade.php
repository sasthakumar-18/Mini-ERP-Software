@props([
    'status',
])

@php
    $value = $status instanceof \BackedEnum ? $status->value : (string) $status;
    $classes = match ($value) {
        'posted', 'paid', 'active' => 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        'cancelled', 'unpaid' => 'bg-red-50 text-red-700 ring-red-600/20',
        'partial', 'low stock' => 'bg-amber-50 text-amber-700 ring-amber-600/20',
        default => 'bg-slate-100 text-slate-700 ring-slate-500/20',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium capitalize ring-1 ring-inset '.$classes]) }}>
    {{ $slot->isEmpty() ? $value : $slot }}
</span>
