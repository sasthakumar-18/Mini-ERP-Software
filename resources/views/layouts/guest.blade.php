<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Sign in') · {{ config('app.name', 'Store Order and inventory Mini System') }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="flex min-h-screen items-center justify-center px-4 py-10">
        <div class="w-full max-w-md">
            <div class="mb-6 flex items-center justify-center gap-2">
                <span class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-teal-500 text-sm font-semibold text-white">OT</span>
                <div class="min-w-0">
                    <p class="text-sm font-semibold leading-snug tracking-wide text-slate-900">Store Order and inventory Mini System</p>
                    <p class="text-xs text-slate-500">Mini ERP</p>
                </div>
            </div>

            @include('layouts.partials.flash')

            <div class="mt-4">
                @yield('content')
            </div>
        </div>
    </div>
</body>
</html>
