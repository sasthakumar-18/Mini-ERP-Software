@extends('layouts.app')

@section('title', 'Sales invoices')

@section('content')
    <x-card>
        <x-list-toolbar :config="[
            'title' => 'Sales invoices',
            'action' => route('sales.invoices.index'),
            'reset_url' => route('sales.invoices.index'),
            'export_url' => route('sales.invoices.export', request()->query()),
            'active_filter_count' => $activeFilterCount,
            'search' => [
                'name' => 'q',
                'value' => $filters['q'],
                'placeholder' => 'Invoice, customer, or email',
            ],
            'date_range' => [
                'range' => $filters['range'],
                'from' => $filters['from_date'],
                'to' => $filters['to_date'],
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
            @can('viewAny', \App\Models\CreditNote::class)
                <x-button href="{{ route('sales.credit-notes.index') }}" variant="secondary">Credit notes</x-button>
            @endcan
            @can('create', \App\Models\SalesInvoice::class)
                <x-button href="{{ route('sales.invoices.create') }}">New invoice</x-button>
            @endcan
        </x-list-toolbar>

        <div class="mt-4">
            @include('sales.invoices.partials.results')
        </div>
    </x-card>

    @include('sales.invoices.partials.cancel-modal')
@endsection
