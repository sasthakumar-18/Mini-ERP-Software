@extends('layouts.app')

@section('title', $customer->name)

@section('content')
    <x-card :title="$customer->name">
        <x-slot:actions>
            @can('update', $customer)
                <x-button href="{{ route('customers.edit', $customer) }}" variant="secondary">Edit</x-button>
            @endcan
            @can('delete', $customer)
                <x-button
                    type="button"
                    variant="danger"
                    data-modal-open="confirm-delete"
                    data-delete-url="{{ route('customers.destroy', $customer) }}"
                    data-delete-name="{{ $customer->name }}"
                >Delete</x-button>
            @endcan
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Email</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $customer->email }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Phone</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $customer->phone ?: '—' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Address</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $customer->address ?: '—' }}</dd>
            </div>
            <x-audit-fields :record="$customer" />
        </dl>
    </x-card>

    <x-card title="Order history">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Invoice</th>
                    <th class="px-4 py-3">Date</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3">Grand total</th>
                </tr>
            </x-slot:head>

            @forelse ($orders as $order)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $order->invoice_number }}</td>
                    <td class="px-4 py-3">{{ $order->invoice_date?->toDateString() }}</td>
                    <td class="px-4 py-3"><x-status-badge :status="$order->status" /></td>
                    <td class="px-4 py-3"><x-money :paise="$order->grand_total_paise" /></td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="px-4 py-6 text-center text-slate-500">No orders yet.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$orders" />
    </x-card>

    @include('partials.confirm-delete')
@endsection
