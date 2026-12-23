@php
    $columns = [
        ['key' => 'name', 'label' => 'Name', 'sortable' => true],
        ['key' => 'email', 'label' => 'Email', 'sortable' => true],
        ['key' => 'companies', 'label' => 'Companies'],
        ['key' => 'status', 'label' => 'Status', 'sortable' => true],
    ];
@endphp

<x-data-table
    :paginator="$users"
    :columns="$columns"
    :sort="$filters['sort']"
    :direction="$filters['direction']"
    :per-page="$filters['per_page']"
    :clear-url="route('users.index')"
    empty-title="No users found"
    empty-message="No users match the current search or filters."
>
    @foreach ($users as $user)
        @php
            $initial = \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($user->name, 0, 1));
        @endphp
        <tr>
            <td class="whitespace-nowrap px-4 py-3 text-slate-500">{{ ($users->firstItem() ?? 1) + $loop->index }}</td>
            <td class="px-4 py-3">
                <div class="flex items-center gap-2">
                    <span class="inline-flex h-7 w-7 items-center justify-center rounded-full bg-teal-100 text-xs font-semibold text-teal-800">{{ $initial }}</span>
                    <a href="{{ route('users.show', $user) }}" class="max-w-40 truncate font-medium text-teal-700 hover:text-teal-800">
                        {{ $user->name }}
                    </a>
                </div>
            </td>
            <td class="px-4 py-3">{{ $user->email }}</td>
            <td class="px-4 py-3">{{ $user->companies->pluck('name')->join(', ') ?: '—' }}</td>
            <td class="whitespace-nowrap px-4 py-3">
                <x-status-badge :status="$user->is_active ? 'active' : 'inactive'" />
            </td>
            <td class="whitespace-nowrap px-4 py-3 text-right">
                <x-action-menu :id="'user-actions-'.$user->id" :label="'Actions for '.$user->name">
                    <x-action-menu.item :href="route('users.show', $user)" icon="view">View</x-action-menu.item>
                    @can('update', $user)
                        <x-action-menu.item :href="route('users.edit', $user)" icon="edit">Edit</x-action-menu.item>
                    @endcan
                    @if (! auth()->user()?->is($user))
                        @if ($user->is_active)
                            <x-action-menu.item
                                icon="cancel"
                                data-modal-open="confirm-action"
                                data-confirm-url="{{ route('users.deactivate', $user) }}"
                                data-confirm-message="Deactivate {{ $user->name }}? They will not be able to sign in."
                                data-confirm-label="Deactivate"
                            >Deactivate</x-action-menu.item>
                        @else
                            <x-action-menu.item
                                icon="edit"
                                data-modal-open="confirm-action"
                                data-confirm-url="{{ route('users.activate', $user) }}"
                                data-confirm-message="Activate {{ $user->name }}?"
                                data-confirm-label="Activate"
                            >Activate</x-action-menu.item>
                        @endif
                        @can('delete', $user)
                            <x-action-menu.divider />
                            <x-action-menu.item
                                icon="delete"
                                :danger="true"
                                data-modal-open="confirm-delete"
                                data-delete-url="{{ route('users.destroy', $user) }}"
                                data-delete-name="{{ $user->name }}"
                            >Delete</x-action-menu.item>
                        @endcan
                    @endif
                </x-action-menu>
            </td>
        </tr>
    @endforeach
</x-data-table>
