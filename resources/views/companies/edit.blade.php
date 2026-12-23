@extends('layouts.app')

@section('title', 'Edit company')

@section('content')
    <x-card title="Edit company">
        <form method="POST" action="{{ route('companies.update', $company) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('companies.form', ['company' => $company])
            <div class="flex gap-2">
                <x-button type="submit">Update company</x-button>
                <x-button href="{{ route('companies.show', $company) }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
