@extends('layouts.app')

@section('title', 'Allocate Advance · '.$receipt->receipt_number)

@section('content')
    <div class="mb-1">
        <a href="{{ route($ui['showRoute'], $receipt) }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to {{ $receipt->receipt_number }}</a>
    </div>

    <form
        id="receipt-allocate-form"
        method="POST"
        action="{{ route($ui['allocateStoreRoute'], $receipt) }}"
        class="flex flex-col gap-4"
        data-open-invoices-url="{{ url($ui['openInvoicesBase']) }}"
        data-party-id="{{ $receipt->{$ui['partyIdField']} }}"
        data-available-paise="{{ $receipt->unallocated_paise }}"
        data-no-unpaid-invoices="{{ $ui['noUnpaidInvoices'] }}"
        data-loaded-message="{{ $ui['loadedAdvanceMessage'] }}"
    >
        @csrf

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <x-card title="Allocate advance">
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Receipt</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ $receipt->receipt_number }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">{{ $ui['partyLabel'] }}</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ $receipt->{$ui['partyRelation']}?->name }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Unallocated advance</dt>
                        <dd class="mt-1 text-sm text-slate-900"><x-money :paise="$receipt->unallocated_paise" /></dd>
                    </div>
                    <div>
                        <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Date</dt>
                        <dd class="mt-1 text-sm text-slate-900">{{ $receipt->receipt_date?->toDateString() }}</dd>
                    </div>
                </dl>
            </x-card>

            <x-summary-card :title="$ui['balanceCardTitle']">
                <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                    <dt class="text-slate-500">Outstanding</dt>
                    <dd id="party-outstanding" class="text-right font-medium">₹0.00</dd>
                    <dt class="text-slate-500">Available advance</dt>
                    <dd id="party-advance" class="text-right font-medium">₹0.00</dd>
                </dl>
            </x-summary-card>
        </div>

        @include('receipts.partials.invoice-table', [
            'statusMessage' => 'Loading unpaid invoices…',
            'emptyRowsMessage' => 'Loading unpaid invoices…',
        ])

        <div class="flex justify-end">
            <div class="flex w-full max-w-md flex-col gap-3">
                <x-summary-card title="Advance totals">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-slate-500">Available advance</dt>
                        <dd id="footer-amount" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-500">Allocated</dt>
                        <dd id="footer-allocated" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-900">Remaining advance</dt>
                        <dd id="footer-unallocated" class="text-right text-base font-semibold">₹0.00</dd>
                    </dl>
                    <p id="allocation-overflow" class="mt-3 hidden text-sm text-red-600">Allocated amount cannot exceed the unallocated advance.</p>
                </x-summary-card>
                <div class="flex items-center justify-end gap-3">
                    <x-button href="{{ route($ui['showRoute'], $receipt) }}" variant="secondary">Close</x-button>
                    <x-button type="submit" id="save-receipt">Allocate advance</x-button>
                </div>
            </div>
        </div>
    </form>

    <script type="application/json" id="receipt-old-allocations">@json(old('allocations', []))</script>
@endsection
