@php
    $rateField = $rateField ?? 'unit_price';
    $rateHeader = $rateHeader ?? 'Rate';
    $canEditRate = $canEditRate ?? true;
    $quantityMin = $quantityMin ?? 1;
    $availableQtyLabel = $availableQtyLabel ?? 'Available Qty';
    $showAddLineItem = $showAddLineItem ?? true;
    $showLowStock = $showLowStock ?? false;
    $lockProducts = $lockProducts ?? false;
    $prefilledRows = $prefilledRows ?? [];
@endphp

<div class="overflow-x-auto">
    <table class="w-full min-w-[40rem] border-collapse text-sm">
        <thead>
            <tr class="border-b border-slate-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                <th class="w-14 px-2 py-2">S.NO</th>
                <th class="min-w-[12rem] px-2 py-2">Product</th>
                <th class="w-20 px-2 py-2">Qty</th>
                <th class="w-24 px-2 py-2">{{ $rateHeader }}</th>
                <th class="w-24 px-2 py-2">Tax</th>
                <th class="w-24 px-2 py-2 text-right">Amount</th>
                <th class="w-10 px-2 py-2"><span class="sr-only">Remove</span></th>
            </tr>
        </thead>
        <tbody id="invoice-rows">
            @foreach ($prefilledRows as $index => $row)
                <tr class="invoice-row border-b border-slate-100 align-top" data-row>
                    <td class="px-2 py-3">
                        <div class="flex items-center gap-2">
                            <button type="button" class="js-drag cursor-grab rounded-md px-1 text-slate-400 outline-none focus:ring-2 focus:ring-teal-500/20" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                            <span class="js-serial text-sm font-medium text-slate-700">{{ $index + 1 }}</span>
                        </div>
                    </td>
                    <td class="relative px-2 py-3" data-product-picker data-field>
                        @if (! empty($row['invoice_item_field']))
                            <input type="hidden" name="items[{{ $index }}][{{ $row['invoice_item_field'] }}]" class="js-invoice-item" value="{{ $row['invoice_item_id'] }}">
                        @endif
                        <input type="hidden" name="items[{{ $index }}][product_id]" class="js-product" value="{{ $row['product_id'] }}">
                        <input
                            type="search"
                            class="js-product-search w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                            placeholder="Select Product"
                            autocomplete="off"
                            value="{{ $row['product_name'] }}"
                            @readonly($lockProducts)
                        >
                        <ul class="js-product-results fixed z-50 hidden max-h-48 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
                        <div class="mt-2 grid grid-cols-2 gap-2">
                            <label class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $availableQtyLabel }}</span>
                                <input type="text" class="js-available-qty w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" value="{{ $row['available_qty'] }}" data-stock="{{ $row['available_qty'] }}" readonly>
                            </label>
                            <label class="flex flex-col gap-1">
                                <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Product Code</span>
                                <input type="text" class="js-product-code w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" value="{{ $row['product_code'] }}" readonly>
                            </label>
                        </div>
                        @if (isset($row['remaining_label']))
                            <p class="mt-2 text-xs text-slate-500">{{ $row['remaining_label'] }}: <span class="font-medium text-slate-800">{{ $row['available_qty'] }}</span></p>
                        @endif
                    </td>
                    <td class="px-2 py-3" data-field>
                        <input
                            name="items[{{ $index }}][quantity]"
                            type="number"
                            min="{{ $quantityMin }}"
                            @if (isset($row['max_quantity'])) max="{{ $row['max_quantity'] }}" @endif
                            value="{{ $row['quantity'] }}"
                            class="js-quantity w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                        >
                    </td>
                    <td class="px-2 py-3" data-field>
                        <input
                            @if ($canEditRate) name="items[{{ $index }}][{{ $rateField }}]" @endif
                            inputmode="decimal"
                            class="js-rate w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                            value="{{ $row['rate'] }}"
                            @readonly(! $canEditRate)
                        >
                    </td>
                    <td class="whitespace-nowrap px-2 py-3">
                        <p class="js-tax-percent text-sm text-slate-700">{{ $row['tax_percent'] }}%</p>
                        <p class="js-tax-amount text-xs text-slate-500">—</p>
                    </td>
                    <td class="whitespace-nowrap px-2 py-3 text-right">
                        <p class="js-line-total text-sm font-medium text-slate-900">—</p>
                    </td>
                    <td class="px-2 py-3">
                        @unless ($lockProducts)
                            <button type="button" class="js-remove rounded-md px-2 py-2 text-sm font-medium text-red-600 outline-none hover:bg-red-50 focus:ring-2 focus:ring-red-500/20" aria-label="Remove line">×</button>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
<div data-field data-items-error class="mt-2"></div>

<div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
        @if ($showAddLineItem)
            <x-button type="button" id="add-line-item" variant="secondary">Add Line Item</x-button>
        @endif
        @if ($showLowStock)
            <x-button type="button" id="show-low-stock" variant="secondary" data-modal-open="low-stock-modal">Show less stock products</x-button>
        @endif
    </div>
    <div class="flex items-center gap-2 self-end rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm sm:self-auto">
        <span class="font-semibold uppercase tracking-wide text-slate-500">Total QTY</span>
        <span id="total-qty" class="min-w-[3rem] text-right font-semibold text-slate-900">0.00</span>
    </div>
</div>

<template id="invoice-row-template">
    <tr class="invoice-row border-b border-slate-100 align-top" data-row>
        <td class="px-2 py-3">
            <div class="flex items-center gap-2">
                <button type="button" class="js-drag cursor-grab rounded-md px-1 text-slate-400 outline-none focus:ring-2 focus:ring-teal-500/20" draggable="true" aria-label="Drag to reorder" title="Drag to reorder">⋮⋮</button>
                <span class="js-serial text-sm font-medium text-slate-700">1</span>
            </div>
        </td>
        <td class="relative px-2 py-3" data-product-picker data-field>
            <input type="hidden" name="items[0][product_id]" class="js-product" value="">
            <input
                type="search"
                class="js-product-search w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                placeholder="Select Product"
                autocomplete="off"
            >
            <ul class="js-product-results fixed z-50 hidden max-h-48 overflow-y-auto rounded-md border border-slate-200 bg-white py-1 shadow-lg"></ul>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <label class="flex flex-col gap-1">
                    <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{{ $availableQtyLabel }}</span>
                    <input type="text" class="js-available-qty w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" value="0" readonly>
                </label>
                <label class="flex flex-col gap-1">
                    <span class="text-[10px] font-semibold uppercase tracking-wide text-slate-500">Product Code</span>
                    <input type="text" class="js-product-code w-full rounded-md border border-slate-200 bg-slate-50 px-2 py-1 text-xs text-slate-700 outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20" value="" readonly>
                </label>
            </div>
        </td>
        <td class="px-2 py-3" data-field>
            <input name="items[0][quantity]" type="number" min="{{ $quantityMin }}" value="1" class="js-quantity w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
        </td>
        <td class="px-2 py-3" data-field>
            <input
                name="items[0][{{ $rateField }}]"
                inputmode="decimal"
                class="js-rate w-full rounded-md border border-slate-300 px-3 py-2 text-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                value="0.00"
                @readonly(! $canEditRate)
            >
        </td>
        <td class="whitespace-nowrap px-2 py-3">
            <p class="js-tax-percent text-sm text-slate-700">—</p>
            <p class="js-tax-amount text-xs text-slate-500">—</p>
        </td>
        <td class="whitespace-nowrap px-2 py-3 text-right">
            <p class="js-line-total text-sm font-medium text-slate-900">—</p>
        </td>
        <td class="px-2 py-3">
            <button type="button" class="js-remove rounded-md px-2 py-2 text-sm font-medium text-red-600 outline-none hover:bg-red-50 focus:ring-2 focus:ring-red-500/20" aria-label="Remove line">×</button>
        </td>
    </tr>
</template>
