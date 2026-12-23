@extends('layouts.app')

@section('title', 'Purchase invoices')

@section('content')
    <x-card title="Purchase invoices">
        <x-slot:actions>
            <x-button href="{{ route('vendors.index') }}" variant="secondary">Vendors</x-button>
            <x-button href="{{ route('purchases.debit-notes.index') }}" variant="secondary">Debit notes</x-button>
            <x-button href="{{ route('purchases.invoices.create') }}">New invoice</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('purchases.invoices.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row">
            <div class="min-w-0 flex-1">
                <label for="q" class="sr-only">Search purchase invoices</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search by invoice, vendor, or bill number"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
            </div>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Vendor bill</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Vendor</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Grand total</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($invoices as $invoice)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $invoice->invoice_number }}</td>
                    <td class="px-4 py-3">{{ $invoice->vendor_bill_number ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $invoice->invoice_date?->toDateString() }}</td>
                    <td class="px-4 py-3">{{ $invoice->vendor?->name }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->grand_total_paise" /></td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('purchases.invoices.show', $invoice) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            @if ($invoice->status === \App\Enums\DocumentStatus::Draft)
                                <a href="{{ route('purchases.invoices.edit', $invoice) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            @endif
                            <a href="{{ route('purchases.invoices.print', $invoice) }}" class="text-sm font-medium text-slate-700 hover:underline">Print</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No purchase invoices found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$invoices" />
    </x-card>
@endsection
