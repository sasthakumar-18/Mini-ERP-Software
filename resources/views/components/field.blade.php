@props([
    'label',
    'for' => null,
])

<div data-field {{ $attributes->merge(['class' => 'flex min-w-0 flex-col gap-1 rounded-lg border border-slate-200 bg-white px-3 py-2 shadow-sm focus-within:border-teal-500 focus-within:ring-2 focus-within:ring-teal-500/20']) }}>
    <label @if ($for) for="{{ $for }}" @endif class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">{{ $label }}</label>
    {{ $slot }}
</div>
