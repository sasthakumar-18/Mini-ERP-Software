@extends('layouts.app')

@section('title', 'New Purchase Invoice')

@section('content')
    <div class="mb-1">
        <a href="{{ route('purchases.invoices.index') }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to invoices</a>
    </div>

    <form
        id="purchase-invoice-form"
        method="POST"
        action="{{ route('purchases.invoices.store') }}"
        class="flex flex-col gap-4"
        data-live-totals="1"
        data-can-edit-rate="1"
        data-outstanding-url="{{ url('/purchases/invoices/vendors') }}"
    >
        @csrf
        <x-card>
            <div class="grid gap-3 md:grid-cols-2">
                <x-field label="Vendor" for="vendor_search" class="relative md:col-span-2" data-vendor-picker>
                    <div class="flex items-center gap-2">
                        <input
                            id="vendor_search"
                            type="search"
                            placeholder="Select Vendor"
                            autocomplete="off"
                            value="{{ old('vendor_id') ? $vendors->firstWhere('id', (int) old('vendor_id'))?->name : '' }}"
                            class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                        >
                        <span class="pointer-events-none text-slate-400" aria-hidden="true">▾</span>
                    </div>
                    <input type="hidden" id="vendor_id" name="vendor_id" value="{{ old('vendor_id') }}">
                    <ul id="vendor-search-results" class="absolute left-0 right-0 z-20 mt-2 hidden max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                </x-field>

                <x-field label="Vendor bill number" for="vendor_bill_number">
                    <input
                        id="vendor_bill_number"
                        name="vendor_bill_number"
                        maxlength="50"
                        value="{{ old('vendor_bill_number') }}"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                    >
                </x-field>

                <x-field label="Invoice Date" for="invoice_date">
                    <input
                        id="invoice_date"
                        name="invoice_date"
                        type="date"
                        value="{{ old('invoice_date', now()->toDateString()) }}"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                    >
                </x-field>

                <x-field label="Notes" for="notes" class="md:col-span-2">
                    <textarea
                        id="notes"
                        name="notes"
                        rows="1"
                        placeholder="Optional notes"
                        class="w-full resize-none border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                    >{{ old('notes') }}</textarea>
                </x-field>
            </div>
        </x-card>

        <x-summary-card title="Ledger Outstanding">
            <x-slot:aside>
                <p id="ledger-outstanding" class="text-lg font-semibold text-slate-900">₹0.00</p>
            </x-slot:aside>
            <p id="ledger-outstanding-status" class="text-sm text-slate-500">{{ old('vendor_id') ? 'Loading outstanding…' : 'Select a vendor to load the outstanding balance.' }}</p>
        </x-summary-card>

        <x-card title="Products">
            @include('partials.line-items', [
                'rateField' => 'unit_cost',
                'rateHeader' => 'Unit cost',
                'canEditRate' => true,
                'quantityMin' => 1,
                'availableQtyLabel' => 'Available Qty',
                'showAddLineItem' => true,
            ])
        </x-card>

        <div class="flex justify-end">
            <div class="flex w-full max-w-md flex-col gap-3">
                <x-summary-card title="Order Summary">
                    <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                        <dt class="text-slate-500">Subtotal</dt>
                        <dd id="subtotal" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-500">Tax</dt>
                        <dd id="tax" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-500">Round off</dt>
                        <dd id="round-off" class="text-right font-medium">₹0.00</dd>
                        <dt class="text-slate-900">Grand total</dt>
                        <dd id="grand-total" class="text-right text-base font-semibold">₹0.00</dd>
                    </dl>
                </x-summary-card>
                <div class="flex items-center justify-end gap-3">
                    <p id="submit-status" class="text-sm text-slate-500"></p>
                    <x-button href="{{ route('purchases.invoices.index') }}" variant="secondary">Close</x-button>
                    <x-button type="submit" id="save-purchase-invoice">Save draft</x-button>
                </div>
            </div>
        </div>
    </form>

    <script type="application/json" id="invoice-vendors">@json($vendors)</script>
    <script type="application/json" id="invoice-products">@json($products)</script>
@endsection
