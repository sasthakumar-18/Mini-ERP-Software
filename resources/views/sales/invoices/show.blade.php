@extends('layouts.app')

@section('title', $invoice->invoice_number)

@section('content')
    <x-card :title="$invoice->invoice_number">
        <x-slot:actions>
            <x-button href="{{ route('sales.invoices.print', $invoice) }}" variant="secondary">Print</x-button>
            <x-button href="{{ route('sales.invoices.pdf', $invoice) }}" variant="secondary">Download PDF</x-button>
            @if ($invoice->status === \App\Enums\DocumentStatus::Posted)
                @can('create', \App\Models\CreditNote::class)
                    <x-button href="{{ route('sales.credit-notes.create', ['sales_invoice_id' => $invoice->id]) }}" variant="secondary">Credit note</x-button>
                @endcan
            @endif
            @if ($invoice->status !== \App\Enums\DocumentStatus::Cancelled)
                @can('update', $invoice)
                    @if ($invoice->canBeEdited())
                        <x-button href="{{ route('sales.invoices.edit', $invoice) }}" variant="secondary">Edit</x-button>
                    @else
                        <x-button type="button" variant="secondary" disabled title="{{ $invoice->editBlockedReason() }}">Edit</x-button>
                    @endif
                @endcan
            @endif
            @if ($invoice->status !== \App\Enums\DocumentStatus::Cancelled)
                @can('cancel', $invoice)
                    <x-button
                        type="button"
                        variant="danger"
                        data-modal-open="cancel-invoice"
                        data-cancel-url="{{ route('sales.invoices.cancel', $invoice) }}"
                        data-cancel-name="{{ $invoice->invoice_number }}"
                    >Cancel invoice</x-button>
                @endcan
            @endif
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Date</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $invoice->invoice_date?->toDateString() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$invoice->status" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Payment</dt>
                <dd class="mt-1"><x-status-badge :status="$invoice->payment_status" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Customer</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $invoice->customer?->name }}</dd>
                <dd class="text-sm text-slate-500">{{ $invoice->customer?->email }}</dd>
            </div>
            <x-audit-fields :record="$invoice" />
        </dl>

        @if ($invoice->notes)
            <p class="mt-4 text-sm text-slate-700">{{ $invoice->notes }}</p>
        @endif

        @if ($invoice->status === \App\Enums\DocumentStatus::Cancelled)
            <p class="mt-4 text-sm text-red-700">Cancelled{{ $invoice->cancelled_at ? ' on '.$invoice->cancelled_at->toDayDateTimeString() : '' }}: {{ $invoice->cancel_reason }}</p>
        @endif
    </x-card>

    <x-card title="Items">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Qty</th>
                    <th class="px-4 py-3">Unit price</th>
                    <th class="px-4 py-3">Tax %</th>
                    <th class="px-4 py-3">Line total</th>
                </tr>
            </x-slot:head>

            @foreach ($invoice->items as $item)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $item->product_code }}</td>
                    <td class="px-4 py-3">{{ $item->product_name }}</td>
                    <td class="px-4 py-3">{{ $item->quantity }}</td>
                    <td class="px-4 py-3"><x-money :paise="$item->unit_price_paise" /></td>
                    <td class="px-4 py-3">{{ $item->tax_percent }}</td>
                    <td class="px-4 py-3"><x-money :paise="$item->line_total_paise" /></td>
                </tr>
            @endforeach
        </x-table>

        <dl class="mt-4 ml-auto grid max-w-sm grid-cols-2 gap-y-1 text-sm">
            <dt class="text-slate-500">Subtotal</dt>
            <dd class="text-right"><x-money :paise="$invoice->subtotal_paise" /></dd>
            <dt class="text-slate-500">Tax</dt>
            <dd class="text-right"><x-money :paise="$invoice->tax_paise" /></dd>
            <dt class="text-slate-500">Round off</dt>
            <dd class="text-right"><x-money :paise="$invoice->round_off_paise" /></dd>
            <dt class="font-medium text-slate-900">Grand total</dt>
            <dd class="text-right font-semibold"><x-money :paise="$invoice->grand_total_paise" /></dd>
            <dt class="text-slate-500">Amount received</dt>
            <dd class="text-right"><x-money :paise="$invoice->amount_received_paise" /></dd>
            <dt class="text-slate-500">Balance returned</dt>
            <dd class="text-right"><x-money :paise="$invoice->balance_returned_paise" /></dd>
        </dl>

        @include('partials.invoice-settlement', [
            'invoice' => $invoice,
            'settledLabel' => 'Credited',
            'settledPaise' => $invoice->credited_paise,
        ])
    </x-card>

    @include('partials.payment-history', ['invoice' => $invoice])

    <x-card title="Credit notes">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Note</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Total</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($invoice->creditNotes as $creditNote)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $creditNote->note_number }}</td>
                    <td class="px-4 py-3">{{ $creditNote->note_date?->toDateString() }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$creditNote->status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$creditNote->total_paise" /></td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('sales.credit-notes.show', $creditNote) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            <a href="{{ route('sales.credit-notes.print', $creditNote) }}" class="text-sm font-medium text-slate-700 hover:underline">Print</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-6 text-center text-slate-500">No credit notes for this invoice.</td>
                </tr>
            @endforelse
        </x-table>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection

