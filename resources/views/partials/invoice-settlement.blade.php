@php
    $settledLabel = $settledLabel ?? 'Credited';
    $settledPaise = $settledPaise ?? 0;
@endphp

<dl class="mt-4 ml-auto grid max-w-sm grid-cols-2 gap-y-1 text-sm">
    <dt class="text-slate-500">Total</dt>
    <dd class="text-right"><x-money :paise="$invoice->grand_total_paise" /></dd>
    <dt class="text-slate-500">{{ $settledLabel }}</dt>
    <dd class="text-right"><x-money :paise="$settledPaise" /></dd>
    <dt class="text-slate-500">Paid</dt>
    <dd class="text-right"><x-money :paise="$invoice->paid_paise" /></dd>
    <dt class="font-medium text-slate-900">Balance</dt>
    <dd class="text-right font-semibold"><x-money :paise="$invoice->balance_paise" /></dd>
</dl>
