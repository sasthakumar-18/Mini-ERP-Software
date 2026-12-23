@extends('layouts.app')

@section('title', 'Edit '.$invoice->invoice_number)

@section('content')
    @php
        $selectedCustomerId = (int) old('customer_id', $invoice->customer_id);
        $selectedCustomer = $customers->firstWhere('id', $selectedCustomerId) ?? $invoice->customer;
        $productsById = collect($products)->keyBy('id');
        $invoiceItemsByProduct = $invoice->items->keyBy('product_id');
        $sourceItems = collect(old('items', $invoice->items->map(fn ($item) => [
            'product_id' => $item->product_id,
            'quantity' => $item->quantity,
            'unit_price' => \App\Support\Money::paiseToRupeeInput($item->unit_price_paise),
        ])->all()));
        $prefilledRows = $sourceItems->values()->map(function ($item) use ($productsById, $invoiceItemsByProduct) {
            $productId = (int) ($item['product_id'] ?? 0);
            $product = $productsById->get($productId);
            $invoiceItem = $invoiceItemsByProduct->get($productId);
            $rate = $item['unit_price'] ?? ($invoiceItem
                ? \App\Support\Money::paiseToRupeeInput($invoiceItem->unit_price_paise)
                : \App\Support\Money::paiseToRupeeInput((int) ($product['unit_price_paise'] ?? 0)));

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
        <a href="{{ route('sales.invoices.index') }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to invoices</a>
    </div>

    <form
        id="sales-invoice-edit-form"
        method="POST"
        action="{{ route('sales.invoices.update', $invoice) }}"
        class="flex flex-col gap-4"
        data-live-totals="1"
        data-can-edit-rate="{{ $canEditRate ? '1' : '0' }}"
        data-orders-url="{{ url('/api/customers') }}"
    >
        @csrf
        @method('PUT')

        <x-card>
            <div class="grid gap-3 md:grid-cols-2">
                <x-field label="Customer" for="customer_search" class="relative md:col-span-2" data-customer-picker>
                    <div class="flex items-center gap-2">
                        <input
                            id="customer_search"
                            type="search"
                            placeholder="Select Customer"
                            autocomplete="off"
                            value="{{ $selectedCustomer?->name }}"
                            class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                        >
                        <span class="pointer-events-none text-slate-400" aria-hidden="true">▾</span>
                    </div>
                    <input type="hidden" id="customer_id" name="customer_id" value="{{ $selectedCustomerId ?: '' }}">
                    <ul id="customer-search-results" class="absolute left-0 right-0 z-20 mt-2 hidden max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                </x-field>

                <x-field label="Customer email" for="customer_email">
                    <input
                        id="customer_email"
                        type="email"
                        value="{{ $selectedCustomer?->email }}"
                        readonly
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                    >
                </x-field>

                <x-field label="Customer name" for="customer_name">
                    <input
                        id="customer_name"
                        value="{{ $selectedCustomer?->name }}"
                        readonly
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

                <x-field label="Due Date" for="due_date">
                    <input
                        id="due_date"
                        type="date"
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
            <p id="customer-lookup-status" class="mt-3 text-sm text-slate-500"></p>
        </x-card>

        <x-summary-card title="Ledger Outstanding">
            <x-slot:aside>
                <p id="ledger-outstanding" class="text-lg font-semibold text-slate-900">₹0.00</p>
            </x-slot:aside>
            <p id="ledger-outstanding-status" class="text-sm text-slate-500">{{ $selectedCustomer?->email ? 'Loading outstanding…' : 'Select a customer to load the outstanding balance.' }}</p>
        </x-summary-card>

        <x-card title="Products">
            @include('partials.line-items', [
                'rateField' => 'unit_price',
                'rateHeader' => 'Rate',
                'canEditRate' => $canEditRate,
                'quantityMin' => 1,
                'availableQtyLabel' => 'Available Qty',
                'showAddLineItem' => true,
                'showLowStock' => true,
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

                    <div class="mt-4 flex flex-col gap-3">
                        <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Payment</p>
                        <p class="text-sm text-slate-800">Unpaid</p>
                        <div data-field class="flex flex-col gap-1">
                            <label for="amount_received" class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Amount received (₹)</label>
                            <input
                                id="amount_received"
                                name="amount_received"
                                inputmode="decimal"
                                value="{{ old('amount_received', \App\Support\Money::paiseToRupeeInput($invoice->amount_received_paise)) }}"
                                class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                            >
                            <p class="text-xs text-slate-500">Enter rupees. The server stores and checks this as paise.</p>
                        </div>
                    </div>
                </x-summary-card>
                <div class="flex items-center justify-end gap-3">
                    <p id="submit-status" class="text-sm text-slate-500"></p>
                    <x-button href="{{ route('sales.invoices.index') }}" variant="secondary">Close</x-button>
                    <x-button type="submit" id="update-sales-invoice">Update invoice</x-button>
                </div>
            </div>
        </div>
    </form>

    <x-modal name="low-stock-modal" title="Less stock products">
        <ul id="low-stock-list" class="flex flex-col gap-2 text-sm text-slate-600">
            <li>Loading low stock…</li>
        </ul>
    </x-modal>

    <script type="application/json" id="invoice-customers">@json($customers)</script>
    <script type="application/json" id="invoice-products">@json($products)</script>
@endsection
