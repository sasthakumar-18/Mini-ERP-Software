@extends('layouts.app')

@section('title', 'Edit '.$invoice->invoice_number)

@section('content')
    <x-card :title="'Edit '.$invoice->invoice_number">
        <form method="POST" action="{{ route('purchases.invoices.update', $invoice) }}" data-ajax-form class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            @include('purchases.invoices.partials.form', ['invoice' => $invoice])
            <div class="flex gap-2">
                <x-button type="submit">Update draft</x-button>
                <x-button href="{{ route('purchases.invoices.show', $invoice) }}" variant="secondary">Back</x-button>
            </div>
        </form>
    </x-card>
@endsection
