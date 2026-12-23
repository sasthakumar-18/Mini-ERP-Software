@extends('layouts.app')

@section('title', $company->name)

@section('content')
    <x-card :title="$company->name">
        <x-slot:actions>
            <x-button href="{{ route('companies.edit', $company) }}" variant="secondary">Edit</x-button>
            @if ($company->is_active)
                <x-button
                    type="button"
                    variant="secondary"
                    data-modal-open="confirm-action"
                    data-confirm-url="{{ route('companies.deactivate', $company) }}"
                    data-confirm-message="Deactivate {{ $company->name }}? Users cannot work in this company until it is activated again."
                    data-confirm-label="Deactivate"
                >Deactivate</x-button>
            @else
                <x-button
                    type="button"
                    data-modal-open="confirm-action"
                    data-confirm-url="{{ route('companies.activate', $company) }}"
                    data-confirm-message="Activate {{ $company->name }}?"
                    data-confirm-label="Activate"
                >Activate</x-button>
            @endif
            <x-button
                type="button"
                variant="danger"
                data-modal-open="confirm-delete"
                data-delete-url="{{ route('companies.destroy', $company) }}"
                data-delete-name="{{ $company->name }}"
            >Delete</x-button>
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Code</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $company->code }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$company->is_active ? 'active' : 'inactive'" /></dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">GSTIN</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $company->gstin ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Phone</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $company->phone ?: '—' }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Email</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $company->email ?: '—' }}</dd>
            </div>
            <div class="sm:col-span-2">
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Address</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $company->address ?: '—' }}</dd>
            </div>
        </dl>
    </x-card>

    <x-card title="Assigned users">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Name</th>
                    <th class="px-4 py-3">Email</th>
                    <th class="px-4 py-3">Role</th>
                </tr>
            </x-slot:head>
            @forelse ($company->users as $user)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">
                        <a href="{{ route('users.show', $user) }}" class="text-teal-700 hover:underline">{{ $user->name }}</a>
                    </td>
                    <td class="px-4 py-3">{{ $user->email }}</td>
                    <td class="px-4 py-3">{{ \App\Enums\CompanyRole::tryFrom((string) $user->pivot->role)?->label() ?? $user->pivot->role }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="3" class="px-4 py-6 text-center text-slate-500">No users assigned.</td>
                </tr>
            @endforelse
        </x-table>
    </x-card>

    @include('partials.confirm-delete')
    @include('partials.confirm-action')
@endsection
