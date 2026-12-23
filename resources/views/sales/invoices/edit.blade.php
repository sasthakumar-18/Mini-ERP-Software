@extends('layouts.app')

@section('title', 'Edit '.$invoice->invoice_number)

@section('content')
    <x-card :title="'Edit '.$invoice->invoice_number">
        <form method="POST" action="{{ route('sales.invoices.update', $invoice) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')

            <div class="grid gap-4 sm:grid-cols-2">
                <x-select
                    label="Customer"
                    name="customer_id"
                    :options="$customers->mapWithKeys(fn ($customer) => [$customer->id => $customer->name.' ('.$customer->email.')'])"
                    :value="$invoice->customer_id"
                    placeholder="Select a customer"
                />
                <x-input label="Invoice date" name="invoice_date" type="date" :value="$invoice->invoice_date?->toDateString()" />
            </div>

            <div data-field class="flex flex-col gap-1">
                <label for="notes" class="text-sm font-medium text-slate-700">Notes</label>
                <textarea
                    id="notes"
                    name="notes"
                    rows="2"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >{{ old('notes', $invoice->notes) }}</textarea>
            </div>

            <div>
                <div class="mb-2 flex items-center justify-between">
                    <h3 class="text-sm font-semibold text-slate-900">Items</h3>
                    <x-button type="button" id="add-invoice-item" variant="secondary">Add item</x-button>
                </div>

                <div id="invoice-edit-rows" class="flex flex-col gap-3">
                    @foreach (old('items', $invoice->items->map(fn ($item) => ['product_id' => $item->product_id, 'quantity' => $item->quantity])->all()) as $index => $item)
                        <div class="grid items-end gap-2 rounded-md border border-slate-200 p-3 sm:grid-cols-[minmax(0,1fr)_7rem_auto]" data-edit-row>
                            <div data-field class="flex flex-col gap-1">
                                <label class="text-sm font-medium text-slate-700">Product</label>
                                <select name="items[{{ $index }}][product_id]" class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
                                    <option value="">Select a product</option>
                                    @foreach ($products as $product)
                                        <option value="{{ $product->id }}" @selected((string) ($item['product_id'] ?? '') === (string) $product->id)>
                                            {{ $product->name }} ({{ $product->code }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <x-input label="Qty" name="items[{{ $index }}][quantity]" type="number" min="1" :value="$item['quantity'] ?? 1" />
                            <button type="button" class="js-remove-item rounded-md px-2 py-2 text-sm font-medium text-red-600 hover:bg-red-50">Remove</button>
                        </div>
                    @endforeach
                </div>
            </div>

            <x-input
                label="Amount received (₹)"
                name="amount_received"
                inputmode="decimal"
                :value="\App\Support\Money::paiseToRupeeInput($invoice->amount_received_paise)"
            />

            <div class="flex gap-2">
                <x-button type="submit">Update invoice</x-button>
                <x-button href="{{ route('sales.invoices.show', $invoice) }}" variant="secondary">Back</x-button>
            </div>
        </form>
    </x-card>

    <template id="invoice-edit-row-template">
        <div class="grid items-end gap-2 rounded-md border border-slate-200 p-3 sm:grid-cols-[minmax(0,1fr)_7rem_auto]" data-edit-row>
            <div data-field class="flex flex-col gap-1">
                <label class="text-sm font-medium text-slate-700">Product</label>
                <select name="items[0][product_id]" class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
                    <option value="">Select a product</option>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }} ({{ $product->code }})</option>
                    @endforeach
                </select>
            </div>
            <div data-field class="flex flex-col gap-1">
                <label class="text-sm font-medium text-slate-700">Qty</label>
                <input name="items[0][quantity]" type="number" min="1" value="1" class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
            </div>
            <button type="button" class="js-remove-item rounded-md px-2 py-2 text-sm font-medium text-red-600 hover:bg-red-50">Remove</button>
        </div>
    </template>
@endsection
