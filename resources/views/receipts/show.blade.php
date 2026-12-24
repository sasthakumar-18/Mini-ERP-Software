@extends('layouts.app')

@section('title', $receipt->receipt_number)

@section('content')
    <x-card :title="$receipt->receipt_number">
        <x-slot:actions>
            <x-button href="{{ route($ui['printRoute'], $receipt) }}" variant="secondary">Print</x-button>
            <x-button href="{{ route($ui['pdfRoute'], $receipt) }}" variant="secondary">Download PDF</x-button>
            @if ($receipt->status === \App\Enums\ReceiptStatus::Posted && $receipt->unallocated_paise > 0)
                @can('allocate', $receipt)
                    <x-button href="{{ route($ui['allocateRoute'], $receipt) }}">Allocate Advance</x-button>
                @endcan
            @endif
            @if ($receipt->status !== \App\Enums\ReceiptStatus::Cancelled)
                @can('cancel', $receipt)
                    <x-button
                        type="button"
                        variant="danger"
                        data-modal-open="cancel-invoice"
                        data-cancel-url="{{ route($ui['cancelRoute'], $receipt) }}"
                        data-cancel-name="{{ $receipt->receipt_number }}"
                        data-cancel-message="Cancel {{ $receipt->receipt_number }}? Allocated payments will be reversed and invoice balances recalculated."
                    >Cancel receipt</x-button>
                @endcan
            @endif
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Date</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $receipt->receipt_date?->toDateString() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$receipt->status" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $ui['partyLabel'] }}</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $receipt->{$ui['partyRelation']}?->name }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Method</dt>
                <dd class="mt-1 text-sm capitalize text-slate-900">{{ $receipt->method->value }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Reference</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $receipt->reference ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $ui['amountTotalsLabel'] }}</dt>
                <dd class="mt-1 text-sm text-slate-900"><x-money :paise="$receipt->amount_paise" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Allocated</dt>
                <dd class="mt-1 text-sm text-slate-900"><x-money :paise="$receipt->allocated_paise" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Unallocated</dt>
                <dd class="mt-1 text-sm text-slate-900"><x-money :paise="$receipt->unallocated_paise" /></dd>
            </div>
            <x-audit-fields :record="$receipt" />
        </dl>

        @if ($receipt->notes)
            <p class="mt-4 text-sm text-slate-700">{{ $receipt->notes }}</p>
        @endif

        @if ($receipt->status === \App\Enums\ReceiptStatus::Cancelled)
            <p class="mt-4 text-sm text-red-700">Cancelled{{ $receipt->cancelled_at ? ' on '.$receipt->cancelled_at->toDayDateTimeString() : '' }}: {{ $receipt->cancel_reason }}</p>
        @endif
    </x-card>

    <x-card title="Allocations">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Amount</th>
                    <th class="px-4 py-3">Date</th>
                </tr>
            </x-slot:head>

            @forelse ($receipt->payments as $payment)
                <tr>
                    <td class="px-4 py-3">
                        @if ($payment->payable)
                            <a href="{{ route($ui['invoiceShowRoute'], $payment->payable) }}" class="font-medium text-teal-700 hover:underline">
                                {{ $payment->payable->invoice_number }}
                            </a>
                        @else
                            —
                        @endif
                    </td>
                    <td class="px-4 py-3"><x-money :paise="$payment->amount_paise" /></td>
                    <td class="px-4 py-3">{{ $payment->paid_at?->toDateString() ?? '—' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="px-4 py-6 text-center text-sm text-slate-500">This receipt was kept entirely as advance.</td>
                </tr>
            @endforelse
        </x-table>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
