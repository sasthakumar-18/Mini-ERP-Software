@props([
    'user' => null,
    'at' => null,
])

<td {{ $attributes->merge(['class' => 'px-4 py-3 text-sm']) }}>
    <p class="font-medium text-slate-900">{{ $user?->name ?? '—' }}</p>
    <p class="text-xs text-slate-500">{{ $at?->toDayDateTimeString() ?? '—' }}</p>
</td>
