@extends('layouts.app')

@section('title', 'Edit user')

@section('content')
    <x-card title="Edit user">
        <form method="POST" action="{{ route('users.update', $user) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('users.form', ['user' => $user, 'lastAdminCompanyIds' => $lastAdminCompanyIds])
            <div class="flex gap-2">
                <x-button type="submit">Update user</x-button>
                <x-button href="{{ route('users.show', $user) }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
