@extends('layouts.app')

@section('title', 'Products')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Products',
            'action' => route('products.index'),
            'reset_url' => route('products.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Name or code',
            ],
            'filters' => [
                [
                    'type' => 'select',
                    'name' => 'status',
                    'label' => 'Status',
                    'options' => ['active' => 'Active', 'inactive' => 'Inactive'],
                    'value' => $filters['status'] ?? '',
                    'placeholder' => 'All statuses',
                ],
                [
                    'type' => 'select',
                    'name' => 'low_stock',
                    'label' => 'Stock level',
                    'options' => ['1' => 'Low stock only'],
                    'value' => $filters['low_stock'] ? '1' : '',
                    'placeholder' => 'All stock levels',
                ],
            ],
        ]">
            @can('create', \App\Models\Product::class)
                <x-button href="{{ route('products.create') }}">New product</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('products.partials.results')
        </div>
    </x-card>

    @include('partials.confirm-delete')
@endsection
