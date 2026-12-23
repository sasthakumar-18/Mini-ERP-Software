@props([
    'currentCompany' => null,
    'availableCompanies' => null,
    'currentRole' => null,
])

@php
    $user = auth()->user();
    $userName = $user?->name ?? 'User';
    $initials = collect(preg_split('/\s+/', trim($userName)) ?: [])
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');
    $initials = $initials !== '' ? $initials : 'U';
    $companies = $availableCompanies ?? collect();
@endphp

<div {{ $attributes->merge(['class' => 'relative']) }} data-user-menu>
    <button
        type="button"
        class="relative inline-flex h-10 w-10 items-center justify-center rounded-full bg-teal-600 text-sm font-semibold text-white shadow-sm outline-none transition hover:bg-teal-700 focus:ring-2 focus:ring-teal-500/30"
        data-user-menu-trigger
        aria-haspopup="menu"
        aria-expanded="false"
        aria-controls="user-menu-panel"
        aria-label="Account menu"
    >
        {{ $initials }}
        <span class="absolute bottom-0 right-0 h-2.5 w-2.5 rounded-full border-2 border-white bg-emerald-500" aria-hidden="true"></span>
    </button>

    <div
        id="user-menu-panel"
        data-user-menu-panel
        role="menu"
        aria-label="Account menu"
        hidden
        class="absolute right-0 z-50 mt-2 hidden min-w-56 rounded-md border border-slate-200 bg-white py-1 shadow-lg"
    >
        <div class="px-4 py-3">
            <p class="text-sm text-slate-500">Signed in as</p>
            <p class="text-sm font-semibold text-slate-900">{{ $userName }}</p>
            @if ($currentRole)
                <p class="mt-0.5 text-xs text-slate-500">{{ $currentRole->label() }}</p>
            @endif
        </div>

        <div role="separator" class="my-1 border-t border-slate-200"></div>

        @if ($companies->count() > 1)
            <form method="POST" action="{{ route('companies.switch') }}" id="company-switcher" class="px-4 py-2">
                @csrf
                <label for="company-switcher-select" class="mb-1 block text-xs font-medium uppercase tracking-wide text-slate-500">Company</label>
                <select
                    id="company-switcher-select"
                    name="company_id"
                    class="w-full rounded-md border border-slate-300 bg-white px-2 py-1.5 text-sm text-slate-900 shadow-sm outline-none focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected($currentCompany?->id === $company->id)>
                            {{ $company->name }}
                        </option>
                    @endforeach
                </select>
            </form>
            <div role="separator" class="my-1 border-t border-slate-200"></div>
        @endif

        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button
                type="submit"
                role="menuitem"
                class="flex w-full items-center px-4 py-2 text-left text-sm font-medium text-slate-700 outline-none hover:bg-slate-50 focus:bg-slate-50 focus:ring-2 focus:ring-inset focus:ring-teal-500/20"
            >
                Logout
            </button>
        </form>
    </div>
</div>
