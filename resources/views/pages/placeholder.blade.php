@extends('layouts.app')

@section('title', $title)

@section('content')
    <x-card :title="$title">
        <p class="text-sm text-slate-600">This section will be available in a later step.</p>
    </x-card>
@endsection
