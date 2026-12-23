@extends('layouts.app')

@section('title', 'Debit notes')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Debit notes',
            'action' => route('purchases.debit-notes.index'),
            'reset_url' => route('purchases.debit-notes.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Note, invoice, or vendor',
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
                    'name' => 'vendor_id',
                    'label' => 'Vendor',
                    'options' => $vendors->mapWithKeys(fn ($vendor) => [$vendor->id => $vendor->name]),
                    'value' => $filters['vendor_id'] ?? '',
                    'placeholder' => 'All vendors',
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
            @can('viewAny', \App\Models\PurchaseInvoice::class)
                <x-button href="{{ route('purchases.invoices.index') }}" variant="secondary">Purchase invoices</x-button>
            @endcan
            @can('create', \App\Models\DebitNote::class)
                <x-button href="{{ route('purchases.debit-notes.create') }}">New debit note</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('purchases.debit-notes.partials.results')
        </div>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
