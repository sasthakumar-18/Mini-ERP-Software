@extends('layouts.app')

@section('title', 'Reports')

@section('content')
    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        <x-card title="Sales by date range">
            <p class="text-sm text-slate-600">Posted sales invoices with date, customer, and payment filters.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.sales') }}">Open report</x-button>
            </div>
        </x-card>

        <x-card title="Purchases by date range">
            <p class="text-sm text-slate-600">Posted purchase invoices with date, vendor, and payment filters.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.purchases') }}">Open report</x-button>
            </div>
        </x-card>

        <x-card title="Stock valuation">
            <p class="text-sm text-slate-600">Stock on hand multiplied by the current unit price.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.stock-valuation') }}">Open report</x-button>
            </div>
        </x-card>

        <x-card title="Customer outstanding">
            <p class="text-sm text-slate-600">Unpaid posted sales after payments and posted credit notes.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.customer-outstanding') }}">Open report</x-button>
            </div>
        </x-card>

        <x-card title="Vendor outstanding">
            <p class="text-sm text-slate-600">Unpaid posted purchases after payments and posted debit notes.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.vendor-outstanding') }}">Open report</x-button>
            </div>
        </x-card>

        <x-card title="Ageing">
            <p class="text-sm text-slate-600">Outstanding balances grouped into 0 to 30, 31 to 60, 61 to 90, and over 90 days.</p>
            <div class="mt-4">
                <x-button href="{{ route('reports.ageing') }}">Open report</x-button>
            </div>
        </x-card>
    </div>
@endsection
