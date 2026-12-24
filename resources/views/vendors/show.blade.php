@extends('layouts.app')

@section('title', $vendor->name)

@section('content')
    <x-card :title="$vendor->name">
        <x-slot:actions>
            <x-button href="{{ route('vendors.edit', $vendor) }}" variant="secondary">Edit</x-button>
            <x-button
                type="button"
                variant="danger"
                data-modal-open="confirm-delete"
                data-delete-url="{{ route('vendors.destroy', $vendor) }}"
                data-delete-name="{{ $vendor->name }}"
            >Delete</x-button>
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Email</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $vendor->email ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Phone</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $vendor->phone ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">GSTIN</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $vendor->gstin ?: '—' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Address</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $vendor->address ?: '—' }}</dd>
            </div>
            <x-audit-fields :record="$vendor" />
        </dl>
    </x-card>

    <div class="grid gap-4 md:grid-cols-2">
        <x-card title="Outstanding">
            <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$balances['outstanding_paise']" /></p>
            <p class="mt-1 text-sm text-slate-500">Posted invoices after debits and payments</p>
        </x-card>
        <x-card title="Advance">
            <p class="text-2xl font-semibold text-slate-900"><x-money :paise="$balances['advance_paise']" /></p>
            <p class="mt-1 text-sm text-slate-500">Unallocated posted receipts</p>
        </x-card>
    </div>

    @include('partials.party-statement', [
        'statement' => $statement,
        'exportUrl' => route('vendors.statement', $vendor),
    ])

    <x-card title="Purchase history">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Grand total</th>
                </tr>
            </x-slot:head>

            @forelse ($invoices as $invoice)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">
                        <a href="{{ route('purchases.invoices.show', $invoice) }}" class="text-teal-700 hover:underline">{{ $invoice->invoice_number }}</a>
                    </td>
                    <td class="px-4 py-3">{{ $invoice->invoice_date?->toDateString() }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$invoice->status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$invoice->grand_total_paise" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="px-4 py-6 text-center text-slate-500">No purchase invoices yet.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$invoices" />
    </x-card>

    @include('partials.confirm-delete')
@endsection
