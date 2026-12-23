@extends('layouts.app')

@section('title', 'Vendors')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Vendors',
            'action' => route('vendors.index'),
            'reset_url' => route('vendors.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Name, email, phone, or GSTIN',
            ],
            'filters' => [
                [
                    'type' => 'select',
                    'name' => 'has_gstin',
                    'label' => 'GSTIN',
                    'options' => ['yes' => 'Has GSTIN', 'no' => 'No GSTIN'],
                    'value' => $filters['has_gstin'] ?? '',
                    'placeholder' => 'All vendors',
                ],
            ],
        ]">
            @can('create', \App\Models\Vendor::class)
                <x-button href="{{ route('vendors.create') }}">New vendor</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('vendors.partials.results')
        </div>
    </x-card>

    @include('partials.confirm-delete')
@endsection
