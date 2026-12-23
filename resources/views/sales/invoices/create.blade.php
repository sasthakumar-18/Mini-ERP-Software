@extends('layouts.app')

@section('title', 'New Sales Invoice')

@section('content')
    <div class="mb-1">
        <a href="{{ route('sales.invoices.index') }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to invoices</a>
    </div>

    <form
        id="sales-invoice-form"
        class="flex flex-col gap-4"
        data-lookup-url="{{ url('/api/customers/lookup') }}"
        data-preview-url="{{ url('/api/orders/preview') }}"
        data-order-url="{{ url('/api/orders') }}"
        data-orders-url="{{ url('/api/customers') }}"
        data-pdf-url="{{ url('/sales/invoices') }}"
        data-can-edit-rate="{{ $canEditRate ? '1' : '0' }}"
    >
        <x-card>
            <div class="grid gap-3 md:grid-cols-2">
                <x-field label="Customer" for="customer_search" class="relative md:col-span-2" data-customer-picker>
                    <div class="flex items-center gap-2">
                        <input
                            id="customer_search"
                            type="search"
                            placeholder="Select Customer"
                            autocomplete="off"
                            class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                        >
                        <span class="pointer-events-none text-slate-400" aria-hidden="true">▾</span>
                    </div>
                    <ul id="customer-search-results" class="absolute left-0 right-0 z-20 mt-2 hidden max-h-56 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                </x-field>

                <x-field label="Customer email" for="customer_email">
                    <input
                        id="customer_email"
                        name="customer_email"
                        type="email"
                        placeholder="customer@example.com"
                        autocomplete="off"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                    >
                </x-field>

                <x-field label="Customer name" for="customer_name">
                    <input
                        id="customer_name"
                        name="customer_name"
                        placeholder="Filled from email, or type a new name"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none placeholder:text-slate-400"
                    >
                </x-field>

                <x-field label="Invoice Date" for="invoice_date">
                    <input
                        id="invoice_date"
                        name="invoice_date"
                        type="date"
                        value="{{ now()->toDateString() }}"
                        class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                    >
                </x-field>

                <x-field label="Due Date" for="due_date">
                    <input
                        id="due_date"
                        name="due_date"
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
                    ></textarea>
                </x-field>
            </div>
            <p id="customer-lookup-status" class="mt-3 text-sm text-slate-500"></p>
        </x-card>

        <x-summary-card title="Ledger Outstanding">
            <x-slot:aside>
                <p id="ledger-outstanding" class="text-lg font-semibold text-slate-900">₹0.00</p>
            </x-slot:aside>
            <p id="ledger-outstanding-status" class="text-sm text-slate-500">Select a customer to load the outstanding balance.</p>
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
                <dt class="js-paid-only text-slate-500">Balance to return</dt>
                <dd id="balance" class="js-paid-only text-right font-medium">₹0.00</dd>
            </dl>

            <div class="mt-4 flex flex-col gap-3">
                <p class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Payment</p>
                <div class="flex gap-4 text-sm text-slate-800">
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="payment_status" value="unpaid" class="text-teal-600 focus:ring-teal-500">
                        Unpaid
                    </label>
                    <label class="inline-flex items-center gap-2">
                        <input type="radio" name="payment_status" value="paid" class="text-teal-600 focus:ring-teal-500" checked>
                        Paid
                    </label>
                </div>

                <div id="paid-fields" class="grid gap-3">
                    <x-field label="Payment Mode" for="payment_mode">
                        <select
                            id="payment_mode"
                            name="payment_mode"
                            class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                        >
                            @foreach (\App\Enums\PaymentMethod::cases() as $method)
                                <option value="{{ $method->value }}" @selected($method === \App\Enums\PaymentMethod::Cash)>{{ ucfirst($method->value) }}</option>
                            @endforeach
                        </select>
                    </x-field>

                    <div data-field class="flex flex-col gap-1">
                        <label for="amount_received" class="text-[11px] font-semibold uppercase tracking-wide text-slate-500">Amount received (₹)</label>
                        <input
                            id="amount_received"
                            name="amount_received"
                            inputmode="decimal"
                            placeholder="0.00"
                            class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                        >
                        <p class="text-xs text-slate-500">Enter rupees. The server stores and checks this as paise.</p>
                    </div>

                    <div id="denominations" class="rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600">
                        Enter an amount received to see the change breakdown.
                    </div>
                </div>
            </div>
            </x-summary-card>
            <div class="flex items-center justify-end gap-3">
                <p id="submit-status" class="text-sm text-slate-500"></p>
                <x-button href="{{ route('sales.invoices.index') }}" variant="secondary">Close</x-button>
                <x-button type="submit" id="generate-bill">Generate Bill</x-button>
            </div>
            </div>
        </div>
    </form>

    <x-modal name="low-stock-modal" title="Less stock products">
        <ul id="low-stock-list" class="flex flex-col gap-2 text-sm text-slate-600">
            <li>Loading low stock…</li>
        </ul>
    </x-modal>

    <section id="invoice-bill" class="hidden rounded-lg border border-slate-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Sales invoice</p>
                <h2 id="bill-number" class="text-xl font-semibold"></h2>
                <p id="bill-meta" class="text-sm text-slate-600"></p>
            </div>
            <div class="no-print flex gap-2">
                <x-button type="button" id="print-bill" variant="secondary">Print</x-button>
                <x-button href="#" id="download-pdf">Download PDF</x-button>
            </div>
        </div>

        <div id="bill-customer" class="mt-4 text-sm text-slate-700"></div>
        <div id="bill-items" class="mt-4"></div>
        <dl id="bill-totals" class="mt-4 grid max-w-sm grid-cols-2 gap-y-1 text-sm"></dl>
        <div id="bill-change" class="mt-4 text-sm text-slate-700"></div>
    </section>

    <script type="application/json" id="invoice-customers">@json($customers)</script>
    <script type="application/json" id="invoice-products">@json($products)</script>
@endsection
