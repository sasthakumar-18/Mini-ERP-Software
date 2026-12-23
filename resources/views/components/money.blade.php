@props([
    'paise',
])

<span {{ $attributes }}>{{ \App\Support\Money::formatPaise((int) $paise) }}</span>
