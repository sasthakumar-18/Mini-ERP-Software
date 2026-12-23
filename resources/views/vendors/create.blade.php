@extends('layouts.app')

@section('title', 'New vendor')

@section('content')
    <x-card title="New vendor">
        <form method="POST" action="{{ route('vendors.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('vendors.form')
            <div class="flex gap-2">
                <x-button type="submit">Save vendor</x-button>
                <x-button href="{{ route('vendors.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
