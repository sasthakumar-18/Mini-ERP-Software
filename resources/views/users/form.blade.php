@php
    $user = $user ?? null;
    $lastAdminCompanyIds = $lastAdminCompanyIds ?? [];
    $selectedMemberships = old('memberships', collect($memberships)->map(fn ($role, $companyId) => [
        'company_id' => $companyId,
        'role' => $role,
    ])->values()->all());
    $selectedByCompany = collect($selectedMemberships)->mapWithKeys(
        fn ($membership) => [(int) ($membership['company_id'] ?? 0) => $membership['role'] ?? '']
    );
    $isOwnAccount = $user !== null && auth()->id() === $user->id;
@endphp

<div class="grid gap-4 md:grid-cols-2">
    <x-input label="Name" name="name" :value="$user?->name" required />
    <x-input label="Email" name="email" type="email" :value="$user?->email" required />
    <x-input label="Password" name="password" type="password" :required="$user === null" autocomplete="new-password" />
    <x-input label="Confirm password" name="password_confirmation" type="password" :required="$user === null" autocomplete="new-password" />

    @if ($isOwnAccount)
        <input type="hidden" name="is_active" value="1">
        <p class="text-sm text-slate-600">You cannot deactivate your own account.</p>
    @else
        <label class="flex items-center gap-2 text-sm text-slate-700">
            <input type="hidden" name="is_active" value="0">
            <input type="checkbox" name="is_active" value="1" class="rounded border-slate-300 text-teal-600 focus:ring-teal-500" @checked(old('is_active', $user?->is_active ?? true))>
            Active
        </label>
        @error('is_active')
            <p class="text-sm text-red-600" data-error-for="is_active">{{ $message }}</p>
        @enderror
    @endif
</div>

<x-card title="Company assignment" class="mt-6">
    <p class="mb-3 text-sm text-slate-600">Allocate companies and a role for this user. A company must keep at least one admin.</p>

    @error('memberships')
        <p class="mb-3 text-sm text-red-600" data-error-for="memberships">{{ $message }}</p>
    @enderror

    <div class="flex flex-col gap-3">
        @foreach ($companies as $index => $company)
            @php
                $assignedRole = $selectedByCompany->get($company->id);
                $isLastAdmin = in_array($company->id, $lastAdminCompanyIds, true);
                $roleField = 'memberships['.$index.'][role]';
            @endphp
            <div class="grid gap-3 rounded-md border border-slate-200 p-3 md:grid-cols-[minmax(0,1fr)_12rem] md:items-center">
                <div class="flex flex-col gap-1">
                    <label class="flex items-center gap-2 text-sm text-slate-800">
                        <input
                            type="checkbox"
                            class="rounded border-slate-300 text-teal-600 focus:ring-teal-500"
                            data-membership-toggle
                            data-company-id="{{ $company->id }}"
                            data-company-name="{{ $company->name }}"
                            data-last-admin="{{ $isLastAdmin ? 1 : 0 }}"
                            @checked($assignedRole)
                        >
                        <span>{{ $company->name }} <span class="text-slate-500">({{ $company->code }})</span></span>
                    </label>
                    @if ($isLastAdmin)
                        <p class="pl-6 text-xs text-amber-700">This user is the only admin of this company.</p>
                    @endif
                    @unless ($company->is_active)
                        <p class="pl-6 text-xs text-slate-500">Inactive company</p>
                    @endunless
                </div>
                <div>
                    <input type="hidden" name="memberships[{{ $index }}][company_id]" value="{{ $company->id }}" data-membership-company="{{ $company->id }}" @disabled(! $assignedRole)>
                    @if ($isLastAdmin)
                        <input type="hidden" name="memberships[{{ $index }}][role]" value="admin" data-membership-role-lock="{{ $company->id }}">
                    @endif
                    <x-select
                        :name="$roleField"
                        :options="$roles"
                        :value="$assignedRole"
                        placeholder="Select role"
                        data-membership-role="{{ $company->id }}"
                        :disabled="! $assignedRole || $isLastAdmin"
                    />
                </div>
            </div>
        @endforeach
    </div>
</x-card>
