@php
    $product = $product ?? null;
@endphp

<div class="grid gap-4 sm:grid-cols-2">
    <x-input label="Code" name="code" :value="$product?->code" maxlength="50" />
    <x-input label="Name" name="name" :value="$product?->name" maxlength="150" />
    <x-input
        label="Unit price (₹)"
        name="unit_price"
        inputmode="decimal"
        :value="$product ? \App\Support\Money::paiseToRupeeInput($product->unit_price_paise) : null"
        placeholder="0.00"
    />
    <x-input label="Tax percent" name="tax_percent" inputmode="decimal" :value="$product?->tax_percent" placeholder="0.00" />

    @if ($product)
        <div class="flex flex-col gap-1">
            <span class="text-sm font-medium text-slate-700">Stock on hand</span>
            <p class="rounded-md border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-700">{{ $product->stock_on_hand }}</p>
            <p class="text-xs text-slate-500">Stock changes through sales, purchases, and inventory adjustments.</p>
        </div>
    @else
        <x-input label="Opening stock" name="opening_stock" type="number" min="0" value="0" />
    @endif

    <x-input label="Reorder level" name="reorder_level" type="number" min="0" :value="$product?->reorder_level" />
</div>

<div data-field class="mt-4 flex items-center gap-2">
    <input type="hidden" name="is_active" value="0">
    <input
        id="is_active"
        type="checkbox"
        name="is_active"
        value="1"
        class="h-4 w-4 rounded border-slate-300 text-teal-600 focus:ring-teal-500"
        @checked(filter_var(old('is_active', $product?->is_active ?? true), FILTER_VALIDATE_BOOLEAN))
    >
    <label for="is_active" class="text-sm font-medium text-slate-700">Active</label>
</div>
