@extends('layouts.app')

@section('title', 'Edit customer')

@section('content')
    <x-card title="Edit customer">
        <form method="POST" action="{{ route('customers.update', $customer) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('customers.form', ['customer' => $customer])
            <div class="flex gap-2">
                <x-button type="submit">Update customer</x-button>
                <x-button href="{{ route('customers.show', $customer) }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
