@extends('layouts.app')

@section('title', 'New purchase invoice')

@section('content')
    <x-card title="New purchase invoice">
        <form method="POST" action="{{ route('purchases.invoices.store') }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @include('purchases.invoices.partials.form')
            <div class="flex gap-2">
                <x-button type="submit">Save draft</x-button>
                <x-button href="{{ route('purchases.invoices.index') }}" variant="secondary">Cancel</x-button>
            </div>
        </form>
    </x-card>
@endsection
