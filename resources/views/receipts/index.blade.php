@extends('layouts.app')

@section('title', $ui['title'])

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => $ui['title'],
            'action' => route($ui['indexRoute']),
            'reset_url' => route($ui['indexRoute']),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => $ui['searchPlaceholder'],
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
                    'name' => 'status',
                    'label' => 'Status',
                    'options' => $statuses,
                    'value' => $filters['status'] ?? '',
                    'placeholder' => 'All statuses',
                ],
                [
                    'type' => 'select',
                    'name' => $ui['partyIdField'],
                    'label' => $ui['partyLabel'],
                    'options' => $parties->mapWithKeys(fn ($party) => [$party->id => $party->name]),
                    'value' => $filters[$ui['partyIdField']] ?? '',
                    'placeholder' => 'All '.strtolower($ui['partyLabel']).'s',
                ],
                [
                    'type' => 'amount_range',
                    'min_name' => 'min_amount',
                    'max_name' => 'max_amount',
                    'min_value' => $filters['min_amount'] ?? '',
                    'max_value' => $filters['max_amount'] ?? '',
                ],
            ],
        ]">
            @can('create', $ui['modelClass'])
                <x-button href="{{ route($ui['createRoute']) }}">{{ $ui['createButton'] }}</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('receipts.partials.results')
        </div>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
