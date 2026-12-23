@extends('layouts.guest')

@section('title', 'Select company')

@section('content')
    <x-card title="Select a company">
        @if ($companies->isEmpty())
            <p class="text-sm text-slate-600">Your account is not assigned to an active company. Ask an administrator to grant access.</p>
        @else
            <form method="POST" action="{{ route('companies.select.store') }}" class="flex flex-col gap-4">
                @csrf

                <fieldset class="flex flex-col gap-2">
                    <legend class="text-sm font-medium text-slate-700">Company</legend>
                    @foreach ($companies as $company)
                        <label class="flex cursor-pointer items-start gap-3 rounded-md border border-slate-200 px-3 py-2 hover:bg-slate-50">
                            <input
                                type="radio"
                                name="company_id"
                                value="{{ $company->id }}"
                                class="mt-1 text-teal-600 focus:ring-teal-500"
                                @checked((string) old('company_id') === (string) $company->id || ($loop->first && old('company_id') === null))
                                required
                            >
                            <span>
                                <span class="block text-sm font-medium text-slate-900">{{ $company->name }}</span>
                                <span class="block text-xs text-slate-500">{{ $company->code }}</span>
                            </span>
                        </label>
                    @endforeach
                    @error('company_id')
                        <p class="text-sm text-red-600" data-error-for="company_id">{{ $message }}</p>
                    @enderror
                </fieldset>

                <x-button type="submit" class="w-full">Continue</x-button>
            </form>
        @endif

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <x-button type="submit" variant="secondary" class="w-full">Sign out</x-button>
        </form>
    </x-card>
@endsection
