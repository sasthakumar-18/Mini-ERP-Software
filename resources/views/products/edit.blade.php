@extends('layouts.app')

@section('title', 'Edit product')

@section('content')
    <x-card title="Edit product">
        <form method="POST" action="{{ route('products.update', $product) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('products.form', ['product' => $product])
            <div class="flex gap-2">
                <x-button type="submit">Update product</x-button>
                <x-button href="{{ route('products.show', $product) }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
