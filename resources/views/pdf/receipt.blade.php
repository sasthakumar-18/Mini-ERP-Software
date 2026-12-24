<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $receipt->receipt_number }}</title>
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
        $party = $receipt->{$ui['partyRelation']};
    @endphp

    @include('pdf.partials.company', ['company' => $company ?? $receipt->company])

    <h1>{{ $ui['pdfHeading'] }}</h1>
    <p>
        Receipt: {{ $receipt->receipt_number }}<br>
        Date: {{ $receipt->receipt_date?->toDateString() }}<br>
        {{ $ui['partyLabel'] }}: {{ $party?->name }}<br>
        Method: {{ $receipt->method->value }}<br>
        @if ($receipt->reference)
            Reference: {{ $receipt->reference }}<br>
        @endif
        Status: {{ $receipt->status->value }}
    </p>

    <table>
        <thead>
            <tr>
                <th>Invoice</th>
                <th>Date</th>
                <th class="right">Allocated</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($receipt->payments as $payment)
                <tr>
                    <td>{{ $payment->payable?->invoice_number ?? '—' }}</td>
                    <td>{{ $payment->paid_at?->toDateString() ?? '—' }}</td>
                    <td class="right">{{ $formatPaise($payment->amount_paise) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3">No invoice allocations. Amount kept as advance.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="totals">
        <tr>
            <td>{{ ucfirst($ui['amountTotalsLabel']) }}</td>
            <td class="right">{{ $formatPaise($receipt->amount_paise) }}</td>
        </tr>
        <tr>
            <td>Allocated</td>
            <td class="right">{{ $formatPaise($receipt->allocated_paise) }}</td>
        </tr>
        <tr>
            <td>Unallocated</td>
            <td class="right">{{ $formatPaise($receipt->unallocated_paise) }}</td>
        </tr>
    </table>
</body>
</html>
