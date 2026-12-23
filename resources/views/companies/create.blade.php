@extends('layouts.app')

@section('title', 'New company')

@section('content')
    <x-card title="New company">
        <form method="POST" action="{{ route('companies.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('companies.form')
            <div class="flex gap-2">
                <x-button type="submit">Save company</x-button>
                <x-button href="{{ route('companies.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
