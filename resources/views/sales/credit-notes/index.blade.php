@extends('layouts.app')

@section('title', 'Credit notes')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Credit notes',
            'action' => route('sales.credit-notes.index'),
            'reset_url' => route('sales.credit-notes.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Note, invoice, or customer',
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
                    'name' => 'customer_id',
                    'label' => 'Customer',
                    'options' => $customers->mapWithKeys(fn ($customer) => [$customer->id => $customer->name]),
                    'value' => $filters['customer_id'] ?? '',
                    'placeholder' => 'All customers',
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
            @can('viewAny', \App\Models\SalesInvoice::class)
                <x-button href="{{ route('sales.invoices.index') }}" variant="secondary">Sales invoices</x-button>
            @endcan
            @can('create', \App\Models\CreditNote::class)
                <x-button href="{{ route('sales.credit-notes.create') }}">New credit note</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('sales.credit-notes.partials.results')
        </div>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
