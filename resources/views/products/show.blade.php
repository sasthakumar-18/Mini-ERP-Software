@extends('layouts.app')

@section('title', $product->name)

@section('content')
    <x-card :title="$product->name">
        <x-slot:actions>
            <x-button href="{{ route('products.edit', $product) }}" variant="secondary">Edit</x-button>
            <x-button
                type="button"
                variant="danger"
                data-modal-open="confirm-delete"
                data-delete-url="{{ route('products.destroy', $product) }}"
                data-delete-name="{{ $product->name }}"
            >Delete</x-button>
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Code</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $product->code }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Unit price</dt>
                <dd class="mt-1 text-sm text-slate-900"><x-money :paise="$product->unit_price_paise" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Tax percent</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $product->tax_percent }}%</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Stock on hand</dt>
                <dd class="mt-1 flex items-center gap-2 text-sm text-slate-900">
                    <span>{{ $product->stock_on_hand }}</span>
                    @if ($product->isLowStock())
                        <x-status-badge status="low stock">Low Stock</x-status-badge>
                    @endif
                </dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Reorder level</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $product->reorder_level ?? 'Uses global threshold' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$product->is_active ? 'active' : 'inactive'" /></dd>
            </div>
            <x-audit-fields :record="$product" />
        </dl>
    </x-card>

    @include('partials.confirm-delete')
@endsection
