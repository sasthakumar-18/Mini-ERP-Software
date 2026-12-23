@extends('layouts.app')

@section('title', 'Companies')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Companies',
            'action' => route('companies.index'),
            'reset_url' => route('companies.index'),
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
            ],
        ]">
            @can('create', \App\Models\Company::class)
                <x-button href="{{ route('companies.create') }}">New company</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('companies.partials.results')
        </div>
    </x-card>

    @include('partials.confirm-delete')
    @include('partials.confirm-action')
@endsection
