<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $note->note_number }}</title>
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

    @include('pdf.partials.company', ['company' => $company ?? $note->company])

    <h1>Debit Note</h1>
    <p>
        Note: {{ $note->note_number }}<br>
        Date: {{ $note->note_date?->toDateString() }}<br>
        Vendor: {{ $note->vendor?->name }}<br>
        Purchase invoice: {{ $note->purchaseInvoice?->invoice_number }}<br>
        Reason: {{ $note->reason }}
    </p>

    <table>
        <thead>
            <tr>
                <th>Code</th>
                <th>Product</th>
                <th class="right">Qty</th>
                <th class="right">Unit cost</th>
                <th class="right">Tax %</th>
                <th class="right">Line total</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($note->items as $item)
                <tr>
                    <td>{{ $item->purchaseInvoiceItem?->product_code }}</td>
                    <td>{{ $item->purchaseInvoiceItem?->product_name }}</td>
                    <td class="right">{{ $item->quantity }}</td>
                    <td class="right">{{ $formatPaise($item->unit_cost_paise) }}</td>
                    <td class="right">{{ $item->tax_percent }}</td>
                    <td class="right">{{ $formatPaise($item->line_total_paise) }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>Subtotal</td>
            <td class="right">₹{{ $formatPaise($note->subtotal_paise) }}</td>
        </tr>
        <tr>
            <td>Tax</td>
            <td class="right">₹{{ $formatPaise($note->tax_paise) }}</td>
        </tr>
        <tr>
            <td>Round off</td>
            <td class="right">₹{{ $formatPaise($note->round_off_paise) }}</td>
        </tr>
        <tr>
            <td><strong>Total</strong></td>
            <td class="right"><strong>₹{{ $formatPaise($note->total_paise) }}</strong></td>
        </tr>
    </table>
</body>
</html>
