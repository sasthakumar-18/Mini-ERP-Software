<div style="margin-bottom: 16px;">
    <strong>{{ $company?->name ?? '—' }}</strong><br>
    @if ($company?->address)
        {!! nl2br(e($company->address)) !!}<br>
    @endif
    @if ($company?->gstin)
        GSTIN: {{ $company->gstin }}
    @endif
</div>
