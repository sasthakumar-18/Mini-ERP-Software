@extends('layouts.app')

@section('title', 'New debit note')

@section('content')
    <x-card title="New debit note">
        <div class="mb-4" data-field>
            <label for="debit-note-invoice" class="text-sm font-medium text-slate-700">Posted purchase invoice</label>
            <select
                id="debit-note-invoice"
                class="mt-1 w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
            >
                <option value="">Select a posted purchase invoice</option>
                @foreach ($invoices as $postedInvoice)
                    <option value="{{ $postedInvoice->id }}" @selected($invoice?->id === $postedInvoice->id)>
                        {{ $postedInvoice->invoice_number }} · {{ $postedInvoice->vendor?->name }}
                    </option>
                @endforeach
            </select>
            @error('purchase_invoice_id')
                <p class="mt-1 text-sm text-red-600" data-error-for="purchase_invoice_id">{{ $message }}</p>
            @enderror
        </div>

        @if ($invoices->isEmpty())
            <p class="text-sm text-slate-600">Post a purchase invoice before creating a debit note.</p>
        @elseif ($invoice === null)
            <p class="text-sm text-slate-600">Select a posted purchase invoice to load returnable items.</p>
        @else
            @php
                $oldItems = collect(old('items', []))->keyBy('purchase_invoice_item_id');
                $returnableItems = $invoice->items->filter(fn ($item) => ($remaining[$item->id] ?? 0) > 0);
            @endphp

            <dl class="mb-4 grid gap-4 sm:grid-cols-3">
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Invoice</dt>
                    <dd class="mt-1 text-sm text-slate-900">{{ $invoice->invoice_number }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Vendor</dt>
                    <dd class="mt-1 text-sm text-slate-900">{{ $invoice->vendor?->name }}</dd>
                </div>
                <div>
                    <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Invoice date</dt>
                    <dd class="mt-1 text-sm text-slate-900">{{ $invoice->invoice_date?->toDateString() }}</dd>
                </div>
            </dl>

            @if ($returnableItems->isEmpty())
                <p class="text-sm text-slate-600">Every item on this invoice has already been returned.</p>
            @else
                <form method="POST" action="{{ route('purchases.debit-notes.store') }}" data-ajax-form class="flex flex-col gap-4">
                    @csrf
                    <input type="hidden" name="purchase_invoice_id" value="{{ $invoice->id }}">

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-input label="Note date" name="note_date" type="date" :value="now()->toDateString()" />
                        <x-input label="Reason" name="reason" maxlength="255" />
                    </div>

                    <div>
                        <h3 class="mb-2 text-sm font-semibold text-slate-900">Return items</h3>
                        <p class="mb-3 text-sm text-slate-600">Quantity is limited to purchased minus already returned on posted debit notes. Leave unused lines at 0.</p>

                        <div class="flex flex-col gap-3">
                            @foreach ($returnableItems->values() as $index => $item)
                                @php
                                    $available = $remaining[$item->id] ?? 0;
                                    $returned = $item->quantity - $available;
                                    $oldQuantity = $oldItems->get($item->id)['quantity'] ?? 0;
                                @endphp
                                <div class="grid items-end gap-2 rounded-md border border-slate-200 p-3 sm:grid-cols-[minmax(0,1fr)_6rem_6rem_6rem_7rem]" data-field>
                                    <div>
                                        <p class="text-sm font-medium text-slate-900">{{ $item->product_name }}</p>
                                        <p class="text-xs text-slate-500">{{ $item->product_code }} · <x-money :paise="$item->unit_cost_paise" /></p>
                                    </div>
                                    <div>
                                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Purchased</p>
                                        <p class="text-sm text-slate-900">{{ $item->quantity }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Returned</p>
                                        <p class="text-sm text-slate-900">{{ $returned }}</p>
                                    </div>
                                    <div>
                                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Remaining</p>
                                        <p class="text-sm text-slate-900">{{ $available }}</p>
                                    </div>
                                    <div>
                                        <input type="hidden" name="items[{{ $index }}][purchase_invoice_item_id]" value="{{ $item->id }}">
                                        <x-input
                                            label="Qty"
                                            name="items[{{ $index }}][quantity]"
                                            type="number"
                                            min="0"
                                            max="{{ $available }}"
                                            :value="$oldQuantity"
                                        />
                                    </div>
                                </div>
                            @endforeach
                        </div>

                        @error('items')
                            <p class="mt-2 text-sm text-red-600" data-error-for="items">{{ $message }}</p>
                        @enderror
                    </div>

                    <div class="flex gap-2">
                        <x-button type="submit">Save draft</x-button>
                        <x-button href="{{ route('purchases.debit-notes.index') }}" variant="secondary">Cancel</x-button>
                    </div>
                </form>
            @endif
        @endif
    </x-card>
@endsection
