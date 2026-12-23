@extends('layouts.app')

@section('title', 'Adjust stock')

@section('content')
    <x-card title="Adjust stock">
        <form method="POST" action="{{ route('inventory.adjustments.store') }}" data-ajax-form class="flex max-w-xl flex-col gap-4">
            @csrf

            <x-select
                label="Product"
                name="product_id"
                :options="$productOptions"
                placeholder="Select a product"
            />

            <x-input
                label="Quantity change"
                name="quantity_change"
                type="number"
                placeholder="Use a negative number to reduce stock"
            />
            <p class="-mt-2 text-sm text-slate-600">Positive numbers add stock. Negative numbers reduce stock and cannot take it below zero.</p>

            <x-input label="Reason" name="reason" maxlength="255" />

            <div class="flex gap-2">
                <x-button type="submit">Save adjustment</x-button>
                <x-button href="{{ route('inventory.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
