@extends('layouts.app')

@section('title', 'New product')

@section('content')
    <x-card title="New product">
        <form method="POST" action="{{ route('products.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('products.form')
            <div class="flex gap-2">
                <x-button type="submit">Save product</x-button>
                <x-button href="{{ route('products.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
