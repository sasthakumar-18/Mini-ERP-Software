@extends('layouts.app')

@section('title', 'New Debit Note')

@section('content')
    <div class="mb-1">
        <a href="{{ route('purchases.debit-notes.index') }}" class="rounded-sm text-sm font-medium text-teal-700 outline-none hover:underline focus:ring-2 focus:ring-teal-500/30">Back to debit notes</a>
    </div>

    <div class="flex flex-col gap-4">
        <x-card>
            <x-field label="Posted purchase invoice" for="debit-note-invoice">
                <select
                    id="debit-note-invoice"
                    class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                >
                    <option value="">Select a posted purchase invoice</option>
                    @foreach ($invoices as $postedInvoice)
                        <option value="{{ $postedInvoice->id }}" @selected($invoice?->id === $postedInvoice->id)>
                            {{ $postedInvoice->invoice_number }} · {{ $postedInvoice->vendor?->name }}
                        </option>
                    @endforeach
                </select>
            </x-field>
            @error('purchase_invoice_id')
                <p class="mt-2 text-sm text-red-600" data-error-for="purchase_invoice_id">{{ $message }}</p>
            @enderror
        </x-card>

        @if ($invoices->isEmpty())
            <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">Post a purchase invoice before creating a debit note.</p>
        @elseif ($invoice === null)
            <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">Select a posted purchase invoice to load returnable items.</p>
        @else
            @php
                $oldItems = collect(old('items', []))->keyBy('purchase_invoice_item_id');
                $returnableItems = $invoice->items->filter(fn ($item) => ($remaining[$item->id] ?? 0) > 0);
                $lineProducts = $returnableItems->map(fn ($item) => [
                    'id' => $item->product_id,
                    'invoice_item_id' => $item->id,
                    'code' => $item->product_code,
                    'name' => $item->product_name,
                    'tax_percent' => $item->tax_percent,
                    'unit_cost_paise' => $item->unit_cost_paise,
                    'remaining_quantity' => $remaining[$item->id] ?? 0,
                    'stock_on_hand' => $remaining[$item->id] ?? 0,
                ])->values();
                $prefilledRows = $returnableItems->values()->map(function ($item) use ($oldItems, $remaining) {
                    $available = $remaining[$item->id] ?? 0;

                    return [
                        'invoice_item_field' => 'purchase_invoice_item_id',
                        'invoice_item_id' => $item->id,
                        'product_id' => $item->product_id,
                        'product_name' => $item->product_name,
                        'product_code' => $item->product_code,
                        'quantity' => $oldItems->get($item->id)['quantity'] ?? 0,
                        'max_quantity' => $available,
                        'available_qty' => $available,
                        'remaining_label' => 'Remaining',
                        'rate' => \App\Support\Money::paiseToRupeeInput($item->unit_cost_paise),
                        'tax_percent' => $item->tax_percent,
                    ];
                })->all();
            @endphp

            <x-card>
                <div class="grid gap-3 md:grid-cols-3">
                    <x-field label="Invoice">
                        <p class="text-sm text-slate-900">{{ $invoice->invoice_number }}</p>
                    </x-field>
                    <x-field label="Vendor">
                        <p class="text-sm text-slate-900">{{ $invoice->vendor?->name }}</p>
                    </x-field>
                    <x-field label="Invoice date">
                        <p class="text-sm text-slate-900">{{ $invoice->invoice_date?->toDateString() }}</p>
                    </x-field>
                </div>
            </x-card>

            @if ($returnableItems->isEmpty())
                <p class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-4 py-6 text-sm text-slate-600">Every item on this invoice has already been returned.</p>
            @else
                <form
                    id="debit-note-form"
                    method="POST"
                    action="{{ route('purchases.debit-notes.store') }}"
                    data-ajax-form
                    data-live-totals="1"
                    class="flex flex-col gap-4"
                >
                    @csrf
                    <input type="hidden" name="purchase_invoice_id" value="{{ $invoice->id }}">

                    <x-card>
                        <div class="grid gap-3 md:grid-cols-2">
                            <x-field label="Note date" for="note_date">
                                <input
                                    id="note_date"
                                    name="note_date"
                                    type="date"
                                    value="{{ old('note_date', now()->toDateString()) }}"
                                    class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                                >
                            </x-field>
                            <x-field label="Reason" for="reason">
                                <input
                                    id="reason"
                                    name="reason"
                                    maxlength="255"
                                    value="{{ old('reason') }}"
                                    class="w-full border-0 bg-transparent p-0 text-sm text-slate-900 outline-none"
                                >
                            </x-field>
                        </div>
                    </x-card>

                    <x-card title="Products">
                        <p class="mb-3 text-sm text-slate-600">Quantity is limited to purchased minus already returned on posted debit notes. Leave unused lines at 0.</p>
                        @include('partials.line-items', [
                            'rateField' => 'unit_cost',
                            'rateHeader' => 'Unit cost',
                            'canEditRate' => false,
                            'quantityMin' => 0,
                            'availableQtyLabel' => 'Remaining',
                            'showAddLineItem' => false,
                            'lockProducts' => true,
                            'prefilledRows' => $prefilledRows,
                        ])
                        @error('items')
                            <p class="mt-2 text-sm text-red-600" data-error-for="items">{{ $message }}</p>
                        @enderror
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
                                <x-button href="{{ route('purchases.debit-notes.index') }}" variant="secondary">Close</x-button>
                                <x-button type="submit">Save draft</x-button>
                            </div>
                        </div>
                    </div>
                </form>

                <script type="application/json" id="invoice-products">@json($lineProducts)</script>
            @endif
        @endif
    </div>
@endsection
