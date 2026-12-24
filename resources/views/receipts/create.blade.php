@extends('layouts.app')

@section('title', $ui['createTitle'])

@section('content')
    <div class="mb-1">
        <a href="{{ route($ui['indexRoute']) }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">{{ $ui['backToList'] }}</a>
    </div>

    @php
        $selectedPartyId = (int) old($ui['partyIdField'], $selectedPartyId ?? 0);
        $oldParty = $parties->firstWhere('id', $selectedPartyId);
    @endphp

    <form
        id="receipt-form"
        method="POST"
        action="{{ route($ui['storeRoute']) }}"
        class="flex flex-col gap-4"
        data-open-invoices-url="{{ url($ui['openInvoicesBase']) }}"
        data-party-id-field="{{ $ui['partyIdField'] }}"
        data-amount-field="{{ $ui['amountField'] }}"
        data-select-party-message="{{ $ui['selectPartyMessage'] }}"
        data-no-matching-party="{{ $ui['noMatchingParty'] }}"
        data-no-unpaid-invoices="{{ $ui['noUnpaidInvoices'] }}"
        data-loaded-message="{{ $ui['loadedAllocateMessage'] }}"
        data-empty-invoices-message="{{ $ui['emptyCreateInvoicesMessage'] }}"
        data-overflow-message="{{ $ui['overflowCreateMessage'] }}"
        data-select-party-error="{{ $ui['selectPartyError'] }}"
        data-amount-error="{{ $ui['amountError'] }}"
        data-preselect-invoice="{{ $preselectedInvoiceId ?? '' }}"
        data-preselect-amount="{{ isset($preselectedAmountPaise) ? \App\Support\Money::paiseToRupeeInput((int) $preselectedAmountPaise) : '' }}"
    >
        @csrf

        <div class="grid gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
            <x-card>
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="md:col-span-2">
                        <x-field :label="$ui['partyLabel']" for="party_search" class="relative" data-party-picker>
                            <div class="flex items-center gap-2">
                                <input
                                    id="party_search"
                                    type="search"
                                    placeholder="{{ $ui['partySearchPlaceholder'] }}"
                                    autocomplete="off"
                                    value="{{ $oldParty?->name }}"
                                    class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                                >
                                <span class="pointer-events-none text-slate-400" aria-hidden="true">▾</span>
                            </div>
                            <input type="hidden" id="party_id" name="{{ $ui['partyIdField'] }}" value="{{ $selectedPartyId ?: '' }}">
                            <ul id="party-search-results" class="absolute left-0 right-0 z-20 mt-2 hidden max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                        </x-field>
                        @error($ui['partyIdField'])
                            <p class="mt-1 text-sm text-red-600" data-error-for="{{ $ui['partyIdField'] }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <x-field label="Receipt Date" for="receipt_date">
                            <input
                                id="receipt_date"
                                name="receipt_date"
                                type="date"
                                value="{{ old('receipt_date', now()->toDateString()) }}"
                                class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                            >
                        </x-field>
                        @error('receipt_date')
                            <p class="mt-1 text-sm text-red-600" data-error-for="receipt_date">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <x-field label="Payment Method" for="method">
                            <select id="method" name="method" class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none">
                                @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                    <option value="{{ $method->value }}" @selected(old('method', 'cash') === $method->value)>{{ ucfirst($method->value) }}</option>
                                @endforeach
                            </select>
                        </x-field>
                        @error('method')
                            <p class="mt-1 text-sm text-red-600" data-error-for="method">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <x-field label="Reference No" for="reference">
                            <input
                                id="reference"
                                name="reference"
                                maxlength="100"
                                value="{{ old('reference') }}"
                                placeholder="Optional"
                                class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                            >
                        </x-field>
                        @error('reference')
                            <p class="mt-1 text-sm text-red-600" data-error-for="reference">{{ $message }}</p>
                        @enderror
                    </div>

                    <div>
                        <x-field :label="$ui['amountLabel']" :for="$ui['amountField']">
                            <input
                                id="{{ $ui['amountField'] }}"
                                name="{{ $ui['amountField'] }}"
                                data-receipt-amount
                                inputmode="decimal"
                                value="{{ old($ui['amountField'], isset($preselectedAmountPaise) ? \App\Support\Money::paiseToRupeeInput((int) $preselectedAmountPaise) : '') }}"
                                placeholder="0.00"
                                class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                            >
                        </x-field>
                        @error($ui['amountField'])
                            <p class="mt-1 text-sm text-red-600" data-error-for="{{ $ui['amountField'] }}">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="md:col-span-2">
                        <x-field label="Notes" for="notes">
                            <textarea
                                id="notes"
                                name="notes"
                                rows="1"
                                placeholder="Optional notes"
                                class="w-full resize-none border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                            >{{ old('notes') }}</textarea>
                        </x-field>
                        @error('notes')
                            <p class="mt-1 text-sm text-red-600" data-error-for="notes">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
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
            'statusMessage' => $ui['selectPartyMessage'],
            'emptyRowsMessage' => 'No invoices loaded.',
        ])

        <div class="flex justify-end">
            <div class="flex w-full max-w-md flex-col gap-3">
                <x-summary-card title="Receipt totals">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-slate-500">{{ $ui['amountFooterLabel'] }}</dt>
                        <dd id="footer-amount" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-500">Allocated</dt>
                        <dd id="footer-allocated" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-900">Unallocated (advance)</dt>
                        <dd id="footer-unallocated" class="text-right text-base font-semibold">₹0.00</dd>
                    </dl>
                    <p id="allocation-overflow" class="mt-3 hidden text-sm text-red-600">{{ $ui['overflowCreateMessage'] }}</p>
                </x-summary-card>
                <div class="flex items-center justify-end gap-3">
                    <x-button href="{{ route($ui['indexRoute']) }}" variant="secondary">Close</x-button>
                    <x-button type="submit" id="save-receipt">Save receipt</x-button>
                </div>
            </div>
        </div>
    </form>

    <script type="application/json" id="receipt-parties">@json($parties)</script>
    <script type="application/json" id="receipt-old-allocations">@json(old('allocations', []))</script>
@endsection
