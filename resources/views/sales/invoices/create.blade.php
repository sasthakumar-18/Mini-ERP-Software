@extends('layouts.app')

@section('title', 'New Sales Invoice')

@section('content')
    <div class="mb-1">
        <a href="{{ route('sales.invoices.index') }}" class="text-sm font-medium text-teal-700 hover:underline">Back to invoices</a>
    </div>

    <div class="grid items-start gap-4 xl:grid-cols-[minmax(0,1fr)_20rem]">
        <div class="flex min-w-0 flex-col gap-4">
            <form
                id="sales-invoice-form"
                class="flex flex-col gap-4"
                data-lookup-url="{{ url('/api/customers/lookup') }}"
                data-preview-url="{{ url('/api/orders/preview') }}"
                data-order-url="{{ url('/api/orders') }}"
                data-pdf-url="{{ url('/sales/invoices') }}"
            >
                <x-card title="Customer">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input label="Customer email" name="customer_email" type="email" id="customer_email" placeholder="customer@example.com" autocomplete="off" />
                        <x-input label="Customer name" name="customer_name" id="customer_name" placeholder="Filled from email, or type a new name" />
                    </div>
                    <p id="customer-lookup-status" class="mt-2 text-sm text-slate-500"></p>
                </x-card>

                <x-card title="Products">
                    <div class="hidden gap-2 px-1 text-xs font-semibold uppercase tracking-wide text-slate-500 md:grid md:grid-cols-[minmax(0,1.6fr)_5rem_7rem_7rem_auto]">
                        <span>Product</span>
                        <span>Qty</span>
                        <span>Price</span>
                        <span>Line total</span>
                        <span class="sr-only">Remove</span>
                    </div>

                    <div id="invoice-rows" class="mt-2 flex flex-col gap-3"></div>
                    <div data-field class="mt-2">
                        <input type="hidden" name="items" value="">
                    </div>

                    <div class="mt-4">
                        <x-button type="button" id="add-product" variant="secondary">Add Product</x-button>
                    </div>
                </x-card>

                <x-card title="Payment">
                    <div class="grid gap-4 lg:grid-cols-2">
                        <div data-field class="flex flex-col gap-1">
                            <label for="amount_received" class="text-sm font-medium text-slate-700">Amount received (₹)</label>
                            <input
                                id="amount_received"
                                name="amount_received"
                                inputmode="decimal"
                                placeholder="0.00"
                                class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                            >
                            <p class="text-xs text-slate-500">Enter rupees. The server stores and checks this as paise.</p>
                        </div>

                        <dl class="grid grid-cols-2 gap-x-4 gap-y-2 text-sm">
                            <dt class="text-slate-500">Subtotal</dt>
                            <dd id="subtotal" class="text-right font-medium">₹0.00</dd>
                            <dt class="text-slate-500">Tax</dt>
                            <dd id="tax" class="text-right font-medium">₹0.00</dd>
                            <dt class="text-slate-500">Round off</dt>
                            <dd id="round-off" class="text-right font-medium">₹0.00</dd>
                            <dt class="text-slate-900">Grand total</dt>
                            <dd id="grand-total" class="text-right text-base font-semibold">₹0.00</dd>
                            <dt class="text-slate-500">Balance to return</dt>
                            <dd id="balance" class="text-right font-medium">₹0.00</dd>
                        </dl>
                    </div>

                    <div id="denominations" class="mt-4 rounded-md bg-slate-50 px-3 py-2 text-sm text-slate-600">
                        Enter an amount received to see the change breakdown.
                    </div>

                    <div class="mt-4 flex items-center gap-3">
                        <x-button type="submit" id="generate-bill">Generate Bill</x-button>
                        <p id="submit-status" class="text-sm text-slate-500"></p>
                    </div>
                </x-card>
            </form>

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
        </div>

        <x-card title="Low Stock Alert" class="xl:sticky xl:top-20">
            <ul id="low-stock-list" class="flex flex-col gap-2 text-sm text-slate-600">
                <li>Loading low stock…</li>
            </ul>
        </x-card>
    </div>

    <template id="invoice-row-template">
        <div class="invoice-row grid items-end gap-2 rounded-md border border-slate-200 p-3 md:grid-cols-[minmax(0,1.6fr)_5rem_7rem_7rem_auto] md:items-center md:border-0 md:p-0" data-row>
            <div data-field class="flex flex-col gap-1">
                <label class="text-xs font-medium text-slate-500 md:sr-only">Product</label>
                <select name="items[0][product_id]" class="js-product w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
                    <option value="">Select a product</option>
                    @foreach ($products as $product)
                        <option
                            value="{{ $product->id }}"
                            data-price="{{ $product->unit_price_paise }}"
                            data-tax="{{ $product->tax_percent }}"
                            data-stock="{{ $product->stock_on_hand }}"
                            data-name="{{ $product->name }}"
                        >{{ $product->name }} ({{ $product->code }})</option>
                    @endforeach
                </select>
            </div>
            <div data-field class="flex flex-col gap-1">
                <label class="text-xs font-medium text-slate-500 md:sr-only">Qty</label>
                <input name="items[0][quantity]" type="number" min="1" value="1" class="js-quantity w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
            </div>
            <p class="js-price text-sm text-slate-700">—</p>
            <p class="js-line-total text-sm font-medium text-slate-900">—</p>
            <button type="button" class="js-remove rounded-md px-2 py-2 text-sm font-medium text-red-600 hover:bg-red-50">Remove</button>
        </div>
    </template>
@endsection
