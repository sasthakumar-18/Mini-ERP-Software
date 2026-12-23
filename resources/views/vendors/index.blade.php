@extends('layouts.app')

@section('title', 'Vendors')

@section('content')
    <x-card title="Vendors">
        <x-slot:actions>
            <x-button href="{{ route('vendors.create') }}">New vendor</x-button>
        </x-slot:actions>

        <form method="GET" action="{{ route('vendors.index') }}" class="mb-4 flex flex-col gap-3 sm:flex-row">
            <div class="min-w-0 flex-1">
                <label for="q" class="sr-only">Search vendors</label>
                <input
                    id="q"
                    type="search"
                    name="q"
                    value="{{ $search }}"
                    placeholder="Search by name, email, phone, or GSTIN"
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
                    <th class="px-4 py-3">GSTIN</th>
                    <th class="px-4 py-3"><span class="sr-only">Actions</span></th>
                </tr>
            </x-slot:head>

            @forelse ($vendors as $vendor)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $vendor->name }}</td>
                    <td class="px-4 py-3">{{ $vendor->email ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $vendor->phone ?: '—' }}</td>
                    <td class="px-4 py-3">{{ $vendor->gstin ?: '—' }}</td>
                    <td class="px-4 py-3">
                        <div class="flex justify-end gap-2">
                            <a href="{{ route('vendors.show', $vendor) }}" class="text-sm font-medium text-teal-700 hover:underline">View</a>
                            <a href="{{ route('vendors.edit', $vendor) }}" class="text-sm font-medium text-slate-700 hover:underline">Edit</a>
                            <button
                                type="button"
                                class="text-sm font-medium text-red-600 hover:underline"
                                data-modal-open="confirm-delete"
                                data-delete-url="{{ route('vendors.destroy', $vendor) }}"
                                data-delete-name="{{ $vendor->name }}"
                            >Delete</button>
                        </div>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="px-4 py-6 text-center text-slate-500">No vendors found.</td>
                </tr>
            @endforelse
        </x-table>

        <x-pagination :paginator="$vendors" />
    </x-card>

    @include('partials.confirm-delete')
@endsection
