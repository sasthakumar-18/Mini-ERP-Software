@extends('layouts.app')

@section('title', 'Edit '.$invoice->invoice_number)

@section('content')
    @php
        $selectedVendorId = (int) old('vendor_id', $invoice->vendor_id);
        $selectedVendor = $vendors->firstWhere('id', $selectedVendorId) ?? $invoice->vendor;
        $productsById = collect($products)->keyBy('id');
        $invoiceItemsByProduct = $invoice->items->keyBy('product_id');
        $sourceItems = collect(old('items', $invoice->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'quantity' => $item->quantity,
            'unit_cost' => \App\Support\Money::paiseToRupeeInput($item->unit_cost_paise),
        ])->all()));
        $prefilledRows = $sourceItems->values()->map(function ($item) use ($productsById, $invoiceItemsByProduct) {
            $productId = (int) ($item['product_id'] ?? 0);
            $product = $productsById->get($productId);
            $invoiceItem = $invoiceItemsByProduct->get($productId);
            $rate = $item['unit_cost'] ?? ($invoiceItem
                ? \App\Support\Money::paiseToRupeeInput($invoiceItem->unit_cost_paise)
                : '0.00');

            return [
                'product_id' => $productId ?: '',
                'product_name' => $invoiceItem?->product_name ?? ($product['name'] ?? ''),
                'product_code' => $invoiceItem?->product_code ?? ($product['code'] ?? ''),
                'quantity' => $item['quantity'] ?? 1,
                'available_qty' => $product['stock_on_hand'] ?? 0,
                'rate' => $rate,
                'tax_percent' => $invoiceItem?->tax_percent ?? ($product['tax_percent'] ?? 0),
            ];
        })->all();
    @endphp

    <div class="mb-1">
        <a href="{{ route('purchases.invoices.index') }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to invoices</a>
    </div>

    <form
        id="purchase-invoice-edit-form"
        method="POST"
        action="{{ route('purchases.invoices.update', $invoice) }}"
        class="flex flex-col gap-4"
        data-live-totals="1"
        data-can-edit-rate="1"
        data-outstanding-url="{{ url('/purchases/invoices/vendors') }}"
    >
        @csrf
        @method('PUT')

        <x-card>
            <div class="grid gap-3 md:grid-cols-2">
                <x-field label="Vendor" for="vendor_search" class="relative md:col-span-2" data-vendor-picker>
                    <div class="flex items-center gap-2">
                        <input
                            id="vendor_search"
                            type="search"
                            placeholder="Select Vendor"
                            autocomplete="off"
                            value="{{ $selectedVendor?->name }}"
                            class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                        >
                        <span class="pointer-events-none text-slate-400" aria-hidden="true">▾</span>
                    </div>
                    <input type="hidden" id="vendor_id" name="vendor_id" value="{{ $selectedVendorId ?: '' }}">
                    <ul id="vendor-search-results" class="absolute left-0 right-0 z-20 mt-2 hidden max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                </x-field>

                <x-field label="Vendor bill number" for="vendor_bill_number">
                    <input
                        id="vendor_bill_number"
                        name="vendor_bill_number"
                        maxlength="50"
                        value="{{ old('vendor_bill_number', $invoice->vendor_bill_number) }}"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                    >
                </x-field>

                <x-field label="Invoice Date" for="invoice_date">
                    <input
                        id="invoice_date"
                        name="invoice_date"
                        type="date"
                        value="{{ old('invoice_date', $invoice->invoice_date?->toDateString()) }}"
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
                    >{{ old('notes', $invoice->notes) }}</textarea>
                </x-field>
            </div>
        </x-card>

        <x-summary-card title="Ledger Outstanding">
            <x-slot:aside>
                <p id="ledger-outstanding" class="text-lg font-semibold text-slate-900">₹0.00</p>
            </x-slot:aside>
            <p id="ledger-outstanding-status" class="text-sm text-slate-500">{{ $selectedVendorId ? 'Loading outstanding…' : 'Select a vendor to load the outstanding balance.' }}</p>
        </x-summary-card>

        <x-card title="Products">
            @include('partials.line-items', [
                'rateField' => 'unit_cost',
                'rateHeader' => 'Unit cost',
                'canEditRate' => true,
                'quantityMin' => 1,
                'availableQtyLabel' => 'Available Qty',
                'showAddLineItem' => true,
                'prefilledRows' => $prefilledRows,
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
                    <x-button type="submit" id="save-purchase-invoice">Update invoice</x-button>
                </div>
            </div>
        </div>
    </form>

    <script type="application/json" id="invoice-vendors">@json($vendors)</script>
    <script type="application/json" id="invoice-products">@json($products)</script>
@endsection
