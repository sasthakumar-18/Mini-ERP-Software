@extends('layouts.app')

@section('title', 'New user')

@section('content')
    <x-card title="New user">
        <form method="POST" action="{{ route('users.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('users.form')
            <div class="flex gap-2">
                <x-button type="submit">Save user</x-button>
                <x-button href="{{ route('users.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
