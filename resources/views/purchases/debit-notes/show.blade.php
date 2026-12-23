@extends('layouts.app')

@section('title', $note->note_number)

@section('content')
    <x-card :title="$note->note_number">
        <x-slot:actions>
            <x-button href="{{ route('purchases.debit-notes.print', $note) }}" variant="secondary">Print</x-button>
            <x-button href="{{ route('purchases.debit-notes.pdf', $note) }}" variant="secondary">Download PDF</x-button>
            @if ($note->status === \App\Enums\DocumentStatus::Draft)
                <form method="POST" action="{{ route('purchases.debit-notes.post', $note) }}" data-ajax-form>
                    @csrf
                    <x-button type="submit">Post debit note</x-button>
                </form>
            @endif
            @if ($note->status !== \App\Enums\DocumentStatus::Cancelled)
                <x-button
                    type="button"
                    variant="danger"
                    data-modal-open="cancel-invoice"
                    data-cancel-url="{{ route('purchases.debit-notes.cancel', $note) }}"
                    data-cancel-name="{{ $note->note_number }}"
                >Cancel debit note</x-button>
            @endif
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Date</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $note->note_date?->toDateString() }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$note->status" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Vendor</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $note->vendor?->name }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Purchase invoice</dt>
                <dd class="mt-1 text-sm text-slate-900">
                    @if ($note->purchaseInvoice)
                        <a href="{{ route('purchases.invoices.show', $note->purchaseInvoice) }}" class="text-teal-700 hover:underline">{{ $note->purchaseInvoice->invoice_number }}</a>
                    @endif
                </dd>
            </div>
            <x-audit-fields :record="$note" />
        </dl>

        <p class="mt-4 text-sm text-slate-700">{{ $note->reason }}</p>

        @if ($note->status === \App\Enums\DocumentStatus::Cancelled)
            <p class="mt-4 text-sm text-red-700">Cancelled{{ $note->cancelled_at ? ' on '.$note->cancelled_at->toDayDateTimeString() : '' }}: {{ $note->cancel_reason }}</p>
        @endif
    </x-card>

    <x-card title="Items">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Code</th>
                    <th class="px-4 py-3">Product</th>
                    <th class="px-4 py-3">Qty</th>
                    <th class="px-4 py-3">Unit cost</th>
                    <th class="px-4 py-3">Tax %</th>
                    <th class="px-4 py-3">Line total</th>
                </tr>
            </x-slot:head>

            @foreach ($note->items as $item)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $item->purchaseInvoiceItem?->product_code }}</td>
                    <td class="px-4 py-3">{{ $item->purchaseInvoiceItem?->product_name }}</td>
                    <td class="px-4 py-3">{{ $item->quantity }}</td>
                    <td class="px-4 py-3"><x-money :paise="$item->unit_cost_paise" /></td>
                    <td class="px-4 py-3">{{ $item->tax_percent }}</td>
                    <td class="px-4 py-3"><x-money :paise="$item->line_total_paise" /></td>
                </tr>
            @endforeach
        </x-table>

        <dl class="mt-4 ml-auto grid max-w-sm grid-cols-2 gap-y-1 text-sm">
            <dt class="text-slate-500">Subtotal</dt>
            <dd class="text-right"><x-money :paise="$note->subtotal_paise" /></dd>
            <dt class="text-slate-500">Tax</dt>
            <dd class="text-right"><x-money :paise="$note->tax_paise" /></dd>
            <dt class="text-slate-500">Round off</dt>
            <dd class="text-right"><x-money :paise="$note->round_off_paise" /></dd>
            <dt class="font-medium text-slate-900">Total</dt>
            <dd class="text-right font-semibold"><x-money :paise="$note->total_paise" /></dd>
        </dl>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
