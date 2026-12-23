@extends('layouts.app')

@section('title', 'Users')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Users',
            'action' => route('users.index'),
            'reset_url' => route('users.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Name or email',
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
            @can('create', \App\Models\User::class)
                <x-button href="{{ route('users.create') }}">New user</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('users.partials.results')
        </div>
    </x-card>

    @include('partials.confirm-delete')
    @include('partials.confirm-action')
@endsection
