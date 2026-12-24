<x-card title="Payment history">
    <x-table>
        <x-slot:head>
            <tr>
                <th class="px-4 py-3">Receipt</th>
                <th class="px-4 py-3">Date</th>
                <th class="px-4 py-3">Method</th>
                <th class="px-4 py-3">Amount</th>
                <th class="px-4 py-3">Status</th>
            </tr>
        </x-slot:head>

        @forelse ($invoice->payments as $payment)
            @php
                $receipt = $payment->receipt;
                $receiptUrl = null;

                if ($receipt instanceof \App\Models\SalesReceipt) {
                    $receiptUrl = route('sales.receipts.show', $receipt);
                } elseif ($receipt instanceof \App\Models\PurchaseReceipt) {
                    $receiptUrl = route('purchases.receipts.show', $receipt);
                }
            @endphp
            <tr>
                <td class="px-4 py-3 font-medium text-slate-900">
                    @if ($receiptUrl)
                        <a href="{{ $receiptUrl }}" class="text-teal-700 hover:underline">{{ $receipt->receipt_number }}</a>
                    @else
                        Counter sale
                    @endif
                </td>
                <td class="px-4 py-3">{{ $payment->paid_at?->toDateString() }}</td>
                <td class="px-4 py-3">{{ ucfirst($payment->method?->value ?? '') }}</td>
                <td class="px-4 py-3"><x-money :paise="$payment->amount_paise" /></td>
                <td class="px-4 py-3">{{ $payment->reversed_at ? 'Reversed' : 'Posted' }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="5" class="px-4 py-6 text-center text-slate-500">No payments recorded for this invoice.</td>
            </tr>
        @endforelse
    </x-table>
</x-card>
