@extends('layouts.app')

@section('title', 'Debit notes')

@section('content')
    <x-card title="Debit notes">
        <x-slot:actions>
            <x-button href="{{ route('purchases.invoices.index') }}" variant="secondary">Purchase invoices</x-button>
            <x-button href="{{ route('purchases.debit-notes.create') }}">New debit note</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('purchases.debit-notes.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row">
            <div class="min-w-0 flex-1">
                <label for="q" class="sr-only">Search debit notes</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search by note, invoice, or vendor"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
            </div>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Note</th>
                    <th class="px-4 py-3">Purchase invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Vendor</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Total</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($notes as $note)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $note->note_number }}</td>
                    <td class="px-4 py-3">{{ $note->purchaseInvoice?->invoice_number }}</td>
                    <td class="px-4 py-3">{{ $note->note_date?->toDateString() }}</td>
                    <td class="px-4 py-3">{{ $note->vendor?->name }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$note->status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$note->total_paise" /></td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('purchases.debit-notes.show', $note) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            <a href="{{ route('purchases.debit-notes.print', $note) }}" class="text-sm font-medium text-slate-700 hover:underline">Print</a>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="px-4 py-6 text-center text-slate-500">No debit notes found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$notes" />
    </x-card>
@endsection
