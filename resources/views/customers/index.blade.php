@extends('layouts.app')

@section('title', 'Customers')

@section('content')
    <x-card title="Customers">
        <x-slot:actions>
            <x-button href="{{ route('customers.create') }}">New customer</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('customers.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row">
            <div class="min-w-0 flex-1">
                <label for="q" class="sr-only">Search customers</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search by name, email, or phone"
                    class="w-full rounded-md border border-slate-300 bg-white px-3 py-2 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
            </div>
            <x-button type="submit" variant="secondary">Search</x-button>
        </form>

        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Phone</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($customers as $customer)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $customer->name }}</td>
                    <td class="px-4 py-3">{{ $customer->email }}</td>
                    <td class="px-4 py-3">{{ $customer->phone ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('customers.show', $customer) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            <a href="{{ route('customers.edit', $customer) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            <button
                                type="button"
                                class="text-sm font-medium text-red-600 hover:underline"
                                data-modal-open="confirm-delete"
                                data-delete-url="{{ route('customers.destroy', $customer) }}"
                                data-delete-name="{{ $customer->name }}"
                            >Delete</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="px-4 py-6 text-center text-slate-500">No customers found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$customers" />
    </x-card>

    @include('partials.confirm-delete')
@endsection
