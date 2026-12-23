@extends('layouts.app')

@section('title', 'Edit vendor')

@section('content')
    <x-card title="Edit vendor">
        <form method="POST" action="{{ route('vendors.update', $vendor) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('vendors.form', ['vendor' => $vendor])
            <div class="flex gap-2">
                <x-button type="submit">Update vendor</x-button>
                <x-button href="{{ route('vendors.show', $vendor) }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
