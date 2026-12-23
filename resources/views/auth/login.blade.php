@extends('layouts.guest')

@section('title', 'Sign in')

@section('content')
    <x-card title="Sign in">
        <form method="POST" action="{{ route('login') }}" class="flex flex-col gap-4">
            @csrf

            <x-input label="Email" name="email" type="email" :value="old('email')" required autofocus autocomplete="username" />
            <x-input label="Password" name="password" type="password" required autocomplete="current-password" />

            <label class="flex items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-teal-600 focus:ring-teal-500" @checked(old('remember'))>
                Remember me
            </label>

            <x-button type="submit" class="w-full">Sign in</x-button>
        </form>
    </x-card>
@endsection
