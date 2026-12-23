@extends('layouts.app')

@section('title', 'Customers')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Customers',
            'action' => route('customers.index'),
            'reset_url' => route('customers.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Name, email, or phone',
            ],
            'filters' => [
                [
                    'type' => 'select',
                    'name' => 'has_phone',
                    'label' => 'Phone',
                    'options' => ['yes' => 'Has phone', 'no' => 'No phone'],
                    'value' => $filters['has_phone'] ?? '',
                    'placeholder' => 'All customers',
                ],
            ],
        ]">
            @can('create', \App\Models\Customer::class)
                <x-button href="{{ route('customers.create') }}">New customer</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('customers.partials.results')
        </div>
    </x-card>

    @include('partials.confirm-delete')
@endsection
