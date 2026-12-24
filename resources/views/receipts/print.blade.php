<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $receipt->receipt_number }} · Print</title>
    @vite(['resources/css/app.css'])
    <style>
        @page {
            size: A4;
            margin: 12mm;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                background: white;
            }
        }
    </style>
</head>
<body class="bg-slate-100 text-slate-900">
    <div class="no-print mx-auto flex max-w-[210mm] items-center justify-between gap-3 px-4 py-4">
        <a href="{{ route($ui['showRoute'], $receipt) }}" class="text-sm font-medium text-teal-700 hover:underline">{{ $ui['backToReceipt'] }}</a>
        <button type="button" id="print-invoice" class="inline-flex items-center justify-center rounded-md bg-teal-600 px-3 py-2 text-sm font-medium text-white hover:bg-teal-700">Print A4</button>
    </div>

    <article class="mx-auto min-h-[297mm] w-[210mm] bg-white p-[12mm] shadow-sm print:min-h-0 print:w-auto print:p-0 print:shadow-none">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $ui['printHeading'] }}</p>
                <h1 class="text-2xl font-semibold">{{ $receipt->receipt_number }}</h1>
                <p class="text-sm text-slate-600">{{ $receipt->receipt_date?->toDateString() }}</p>
            </div>
            <div class="text-right text-sm">
                <x-company-letterhead :company="$receipt->company" class="text-right" />
                <p class="mt-1 capitalize">Status: {{ $receipt->status->value }}</p>
                <p class="capitalize">Method: {{ $receipt->method->value }}</p>
            </div>
        </header>

        <section class="mt-4 text-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $ui['partyLabel'] }}</p>
            <p class="font-medium">{{ $receipt->{$ui['partyRelation']}?->name }}</p>
            @if ($receipt->{$ui['partyRelation']}?->email)
                <p>{{ $receipt->{$ui['partyRelation']}->email }}</p>
            @endif
            @if ($receipt->reference)
                <p class="mt-2">Reference: {{ $receipt->reference }}</p>
            @endif
        </section>

        <table class="mt-6 w-full border-collapse text-sm">
            <thead>
                <tr class="border-b border-slate-300 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="py-2 pr-2">Invoice</th>
                    <th class="py-2 pr-2">Date</th>
                    <th class="py-2 text-right">Allocated</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($receipt->payments as $payment)
                    <tr class="border-b border-slate-100">
                        <td class="py-2 pr-2">{{ $payment->payable?->invoice_number ?? '—' }}</td>
                        <td class="py-2 pr-2">{{ $payment->paid_at?->toDateString() ?? '—' }}</td>
                        <td class="py-2 text-right"><x-money :paise="$payment->amount_paise" /></td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="3" class="py-3 text-slate-500">No invoice allocations. Amount kept as advance.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        <dl class="mt-6 ml-auto grid w-64 grid-cols-2 gap-y-1 text-sm">
            <dt>{{ ucfirst($ui['amountTotalsLabel']) }}</dt>
            <dd class="text-right"><x-money :paise="$receipt->amount_paise" /></dd>
            <dt>Allocated</dt>
            <dd class="text-right"><x-money :paise="$receipt->allocated_paise" /></dd>
            <dt class="font-semibold">Unallocated</dt>
            <dd class="text-right font-semibold"><x-money :paise="$receipt->unallocated_paise" /></dd>
        </dl>

        @if ($receipt->status === \App\Enums\ReceiptStatus::Cancelled)
            <p class="mt-4 text-sm text-red-700">Cancelled: {{ $receipt->cancel_reason }}</p>
        @endif
    </article>

    <script>
        document.getElementById('print-invoice')?.addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
