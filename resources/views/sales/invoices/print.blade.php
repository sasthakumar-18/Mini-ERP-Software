<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $invoice->invoice_number }} · Print</title>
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
        <a href="{{ route('sales.invoices.show', $invoice) }}" class="text-sm font-medium text-teal-700 hover:underline">Back to invoice</a>
        <button type="button" id="print-invoice" class="inline-flex items-center justify-center rounded-md bg-teal-600 px-3 py-2 text-sm font-medium text-white hover:bg-teal-700">Print A4</button>
    </div>

    <article class="mx-auto min-h-[297mm] w-[210mm] bg-white p-[12mm] shadow-sm print:min-h-0 print:w-auto print:p-0 print:shadow-none">
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 pb-4">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Sales invoice</p>
                <h1 class="text-2xl font-semibold">{{ $invoice->invoice_number }}</h1>
                <p class="text-sm text-slate-600">{{ $invoice->invoice_date?->toDateString() }}</p>
            </div>
            <div class="text-right text-sm">
                <x-company-letterhead :company="$invoice->company" class="text-right" />
                <p class="mt-1 capitalize">Status: {{ $invoice->status->value }}</p>
                <p class="capitalize">Payment: {{ $invoice->payment_status->value }}</p>
            </div>
        </header>

        <section class="mt-4 text-sm">
            <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Bill to</p>
            <p class="font-medium">{{ $invoice->customer?->name }}</p>
            <p>{{ $invoice->customer?->email }}</p>
            @if ($invoice->customer?->phone)
                <p>{{ $invoice->customer->phone }}</p>
            @endif
            @if ($invoice->customer?->address)
                <p>{{ $invoice->customer->address }}</p>
            @endif
        </section>

        <table class="mt-6 w-full border-collapse text-sm">
            <thead>
                <tr class="border-b border-slate-300 text-left text-xs uppercase tracking-wide text-slate-500">
                    <th class="py-2 pr-2">Code</th>
                    <th class="py-2 pr-2">Product</th>
                    <th class="py-2 pr-2 text-right">Qty</th>
                    <th class="py-2 pr-2 text-right">Unit price</th>
                    <th class="py-2 pr-2 text-right">Tax %</th>
                    <th class="py-2 text-right">Line total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($invoice->items as $item)
                    <tr class="border-b border-slate-100">
                        <td class="py-2 pr-2">{{ $item->product_code }}</td>
                        <td class="py-2 pr-2">{{ $item->product_name }}</td>
                        <td class="py-2 pr-2 text-right">{{ $item->quantity }}</td>
                        <td class="py-2 pr-2 text-right"><x-money :paise="$item->unit_price_paise" /></td>
                        <td class="py-2 pr-2 text-right">{{ $item->tax_percent }}</td>
                        <td class="py-2 text-right"><x-money :paise="$item->line_total_paise" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <dl class="mt-6 ml-auto grid w-64 grid-cols-2 gap-y-1 text-sm">
            <dt>Subtotal</dt>
            <dd class="text-right"><x-money :paise="$invoice->subtotal_paise" /></dd>
            <dt>Tax</dt>
            <dd class="text-right"><x-money :paise="$invoice->tax_paise" /></dd>
            <dt>Round off</dt>
            <dd class="text-right"><x-money :paise="$invoice->round_off_paise" /></dd>
            <dt class="font-semibold">Grand total</dt>
            <dd class="text-right font-semibold"><x-money :paise="$invoice->grand_total_paise" /></dd>
            <dt>Amount received</dt>
            <dd class="text-right"><x-money :paise="$invoice->amount_received_paise" /></dd>
            <dt>Balance returned</dt>
            <dd class="text-right"><x-money :paise="$invoice->balance_returned_paise" /></dd>
        </dl>

        @if ($invoice->notes)
            <p class="mt-6 text-sm text-slate-700">Notes: {{ $invoice->notes }}</p>
        @endif

        @if ($invoice->status === \App\Enums\DocumentStatus::Cancelled)
            <p class="mt-4 text-sm text-red-700">Cancelled: {{ $invoice->cancel_reason }}</p>
        @endif
    </article>

    <script>
        document.getElementById('print-invoice')?.addEventListener('click', function () {
            window.print();
        });
    </script>
</body>
</html>
