<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $invoice->invoice_number }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #111; }
        h1 { font-size: 20px; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-top: 16px; }
        th, td { border: 1px solid #ccc; padding: 6px; text-align: left; }
        th { background: #f3f3f3; }
        .totals { margin-top: 16px; width: 280px; margin-left: auto; }
        .totals td { border: none; padding: 3px 0; }
        .right { text-align: right; }
    </style>
</head>
<body>
    @php
        $formatPaise = function (int $paise): string {
            $sign = $paise < 0 ? '-' : '';
            $absolute = abs($paise);

            return $sign.number_format(intdiv($absolute, 100)).'.'.str_pad((string) ($absolute % 100), 2, '0', STR_PAD_LEFT);
        };
    @endphp

    @include('pdf.partials.company', ['company' => $company ?? $invoice->company])

    <h1>Sales Invoice</h1>
    <p>
        Invoice: {{ $invoice->invoice_number }}<br>
        Date: {{ $invoice->invoice_date?->toDateString() }}<br>
        Customer: {{ $invoice->customer->name }} ({{ $invoice->customer->email }})
    </p>

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Product</th>
                <th class="right">Qty</th>
                <th class="right">Unit price</th>
                <th class="right">Tax %</th>
                <th class="right">Line total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($invoice->items as $item)
                <tr>
                    <td>{{ $item->product_code }}</td>
                    <td>{{ $item->product_name }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ $formatPaise($item->unit_price_paise) }}</td>
                    <td class="right">{{ $item->tax_percent }}</td>
                    <td class="right">{{ $formatPaise($item->line_total_paise) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal</td>
            <td class="right">₹{{ $formatPaise($invoice->subtotal_paise) }}</td>
        </tr>
        <tr>
            <td>Tax</td>
            <td class="right">₹{{ $formatPaise($invoice->tax_paise) }}</td>
        </tr>
        <tr>
            <td>Round off</td>
            <td class="right">₹{{ $formatPaise($invoice->round_off_paise) }}</td>
        </tr>
        <tr>
            <td><strong>Grand total</strong></td>
            <td class="right"><strong>₹{{ $formatPaise($invoice->grand_total_paise) }}</strong></td>
        </tr>
        <tr>
            <td>Amount received</td>
            <td class="right">₹{{ $formatPaise($invoice->amount_received_paise) }}</td>
        </tr>
        <tr>
            <td>Balance returned</td>
            <td class="right">₹{{ $formatPaise($invoice->balance_returned_paise) }}</td>
        </tr>
    </table>
</body>
</html>
