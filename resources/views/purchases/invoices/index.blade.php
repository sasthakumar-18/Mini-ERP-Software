@extends('layouts.app')

@section('title', 'Purchase invoices')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Purchase invoices',
            'action' => route('purchases.invoices.index'),
            'reset_url' => route('purchases.invoices.index'),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Invoice, vendor, or bill number',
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
                    'type' => 'select',
                    'name' => 'payment_status',
                    'label' => 'Payment status',
                    'options' => $paymentStatuses,
                    'value' => $filters['payment_status'] ?? '',
                    'placeholder' => 'All payments',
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
            @can('viewAny', \App\Models\Vendor::class)
                <x-button href="{{ route('vendors.index') }}" variant="secondary">Vendors</x-button>
            @endcan
            @can('viewAny', \App\Models\DebitNote::class)
                <x-button href="{{ route('purchases.debit-notes.index') }}" variant="secondary">Debit notes</x-button>
            @endcan
            @can('create', \App\Models\PurchaseInvoice::class)
                <x-button href="{{ route('purchases.invoices.create') }}">New invoice</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('purchases.invoices.partials.results')
        </div>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
