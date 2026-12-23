@extends('layouts.app')

@section('title', 'New customer')

@section('content')
    <x-card title="New customer">
        <form method="POST" action="{{ route('customers.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('customers.form')
            <div class="flex gap-2">
                <x-button type="submit">Save customer</x-button>
                <x-button href="{{ route('customers.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
