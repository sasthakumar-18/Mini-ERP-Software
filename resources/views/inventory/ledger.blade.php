@extends('layouts.app')

@section('title', 'Stock ledger')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Stock ledger',
            'action' => route('inventory.ledger'),
            'reset_url' => route('inventory.ledger'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Product, code, or reason',
            ],
            'date_range' => [
                'range' => $filters['range'],
                'from' => $filters['from_date'],
                'to' => $filters['to_date'],
                'default' => 'all',
                'labels' => \App\Support\DateRangePreset::optionalLabels(),
            ],
            'filters' => [
                [
                    'type' => 'select',
                    'name' => 'product_id',
                    'label' => 'Product',
                    'options' => $productOptions,
                    'value' => $filters['product_id'] ?? '',
                    'placeholder' => 'All products',
                ],
                [
                    'type' => 'select',
                    'name' => 'type',
                    'label' => 'Movement type',
                    'options' => $typeOptions,
                    'value' => $filters['type'] ?? '',
                    'placeholder' => 'All types',
                ],
            ],
        ]">
            <x-button href="{{ route('inventory.index') }}" variant="secondary">Inventory</x-button>
            @can('adjust', \App\Models\Product::class)
                <x-button href="{{ route('inventory.adjustments.create') }}">Adjust stock</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('inventory.partials.ledger-results')
        </div>
    </x-card>
@endsection
