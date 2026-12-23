@props([
    'company' => null,
])

<div {{ $attributes->merge(['class' => 'text-sm']) }}>
    <p class="font-medium">{{ $company?->name ?? '—' }}</p>
    @if ($company?->address)
        <p class="mt-1 whitespace-pre-line text-slate-600">{{ $company->address }}</p>
    @endif
    @if ($company?->gstin)
        <p class="mt-1">GSTIN: {{ $company->gstin }}</p>
    @endif
</div>
