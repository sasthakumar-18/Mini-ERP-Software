@extends('layouts.app')

@section('title', $user->name)

@section('content')
    <x-card :title="$user->name">
        <x-slot:actions>
            <x-button href="{{ route('users.edit', $user) }}" variant="secondary">Edit</x-button>
            @if (! auth()->user()?->is($user))
                @if ($user->is_active)
                    <x-button
                        type="button"
                        variant="secondary"
                        data-modal-open="confirm-action"
                        data-confirm-url="{{ route('users.deactivate', $user) }}"
                        data-confirm-message="Deactivate {{ $user->name }}? They will not be able to sign in."
                        data-confirm-label="Deactivate"
                    >Deactivate</x-button>
                @else
                    <x-button
                        type="button"
                        data-modal-open="confirm-action"
                        data-confirm-url="{{ route('users.activate', $user) }}"
                        data-confirm-message="Activate {{ $user->name }}?"
                        data-confirm-label="Activate"
                    >Activate</x-button>
                @endif
                <x-button
                    type="button"
                    variant="danger"
                    data-modal-open="confirm-delete"
                    data-delete-url="{{ route('users.destroy', $user) }}"
                    data-delete-name="{{ $user->name }}"
                >Delete</x-button>
            @endif
        </x-slot:actions>

        <dl class="grid gap-4 sm:grid-cols-2">
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Email</dt>
                <dd class="mt-1 text-sm text-slate-900">{{ $user->email }}</dd>
            </div>
            <div>
                <dt class="text-xs font-medium uppercase tracking-wide text-slate-500">Status</dt>
                <dd class="mt-1"><x-status-badge :status="$user->is_active ? 'active' : 'inactive'" /></dd>
            </div>
        </dl>

        @if ($isLastAdmin)
            <p class="mt-4 text-sm text-amber-700">This user is the last admin of at least one company.</p>
        @endif
    </x-card>

    <x-card title="Company roles">
        <x-table>
            <x-slot:head>
                <tr>
                    <th class="px-4 py-3">Company</th>
                    <th class="px-4 py-3">Role</th>
                </tr>
            </x-slot:head>
            @forelse ($user->companies as $company)
                <tr>
                    <td class="px-4 py-3 font-medium text-slate-900">{{ $company->name }}</td>
                    <td class="px-4 py-3">{{ \App\Enums\CompanyRole::tryFrom((string) $company->pivot->role)?->label() ?? $company->pivot->role }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="2" class="px-4 py-6 text-center text-slate-500">No companies assigned.</td>
                </tr>
            @endforelse
        </x-table>
    </x-card>

    @include('partials.confirm-delete')
    @include('partials.confirm-action')
@endsection
