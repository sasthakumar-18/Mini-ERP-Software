<x-mail::message>
# Order confirmation

Hello {{ $invoice->customer->name }},

Thank you for your purchase. Invoice **{{ $invoice->invoice_number }}** is attached as a PDF.

Grand total: ₹{{ number_format(intdiv($invoice->grand_total_paise, 100)) }}.{{ str_pad((string) ($invoice->grand_total_paise % 100), 2, '0', STR_PAD_LEFT) }}

Thanks,<br>
{{ $invoice->company?->name ?: config('app.name') }}
</x-mail::message>
