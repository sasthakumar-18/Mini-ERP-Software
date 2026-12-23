@extends('layouts.app')

@section('title', 'Sales invoices')

@section('content')
    <x-card title="Sales invoices">
        <x-slot:actions>
            <x-button href="{{ route('sales.credit-notes.index') }}" variant="secondary">Credit notes</x-button>
            <x-button href="{{ route('sales.invoices.create') }}">New invoice</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('sales.invoices.index') }}" class="mb-4 grid gap-3 md:grid-cols-2 xl:grid-cols-6">
            <div class="xl:col-span-2">
                <x-input label="Search" name="q" type="search" :value="$search" placeholder="Invoice, customer, or email" />
            </div>
            <x-input label="From date" name="from_date" type="date" :value="$fromDate" />
            <x-input label="To date" name="to_date" type="date" :value="$toDate" />
            <x-select label="Status" name="status" :options="$statuses" :value="$status" placeholder="All statuses" />
            <x-select label="Payment" name="payment_status" :options="$paymentStatuses" :value="$paymentStatus" placeholder="All payments" />
            <div class="flex items-end gap-2 md:col-span-2 xl:col-span-6">
                <x-button type="submit" variant="secondary">Filter</x-button>
                <x-button href="{{ route('sales.invoices.index') }}" variant="secondary">Reset</x-button>
            </div>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Customer</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Payment</th>
                    <th class="px-4 py-3">Grand total</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($invoices as $invoice)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $invoice->invoice_number }}</td>
                    <td class="px-4 py-3">{{ $invoice->invoice_date?->toDateString() }}</td>
                    <td class="px-4 py-3">{{ $invoice->customer?->name }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->payment_status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->grand_total_paise" /></td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('sales.invoices.show', $invoice) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            @if ($invoice->status === \App\Enums\DocumentStatus::Draft)
                                <a href="{{ route('sales.invoices.edit', $invoice) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            @endif
                            <a href="{{ route('sales.invoices.print', $invoice) }}" class="text-sm font-medium text-slate-700 hover:underline">Print</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No invoices found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$invoices" />
    </x-card>
@endsection
