<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>@yield('title', 'Dashboard') · {{ config('app.name', 'Order Task') }}</title>

    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="flex min-h-screen">
        <div id="sidebar-backdrop" class="fixed inset-0 z-30 hidden bg-slate-900/50 lg:hidden"></div>

        <aside id="app-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col bg-slate-900 text-slate-100 transition-transform lg:static lg:translate-x-0">
            <div class="flex h-16 items-center gap-2 border-b border-slate-800 px-5">
                <span class="inline-flex h-8 w-8 items-center justify-center rounded-md bg-teal-500 text-sm font-semibold text-white">OT</span>
                <span class="text-sm font-semibold tracking-wide">Order Task</span>
            </div>

            <nav class="flex flex-1 flex-col gap-1 p-3">
                @php
                    $navItems = [
                        ['label' => 'Dashboard', 'route' => 'dashboard', 'active' => 'dashboard'],
                        ['label' => 'Products', 'route' => 'products.index', 'active' => 'products.*'],
                        ['label' => 'Customers', 'route' => 'customers.index', 'active' => 'customers.*'],
                        ['label' => 'Vendors', 'route' => 'vendors.index', 'active' => 'vendors.*'],
                        ['label' => 'Sales', 'route' => 'sales.invoices.index', 'active' => 'sales.*'],
                        ['label' => 'Purchase', 'route' => 'purchases.invoices.index', 'active' => 'purchases.*'],
                        ['label' => 'Inventory', 'route' => 'inventory.index', 'active' => 'inventory.*'],
                        ['label' => 'Reports', 'route' => 'reports.index', 'active' => 'reports.*'],
                    ];
                @endphp

                @foreach ($navItems as $item)
                    @php
                        $active = request()->routeIs($item['active']);
                    @endphp
                    <a
                        href="{{ route($item['route']) }}"
                        class="rounded-md px-3 py-2 text-sm font-medium {{ $active ? 'bg-teal-500 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                    >
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-slate-200 bg-white px-4 sm:px-6">
                <div class="flex items-center gap-3">
                    <button
                        type="button"
                        id="sidebar-toggle"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-md border border-slate-300 text-slate-700 lg:hidden"
                        aria-label="Toggle sidebar"
                    >
                        <span class="text-lg leading-none">☰</span>
                    </button>
                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-slate-500">Mini ERP</p>
                        <h1 class="text-base font-semibold text-slate-900">@yield('title', 'Dashboard')</h1>
                    </div>
                </div>

                <div class="text-sm text-slate-600">
                    {{ now()->toFormattedDateString() }}
                </div>
            </header>

            <main class="flex min-w-0 flex-1 flex-col gap-4 p-4 sm:p-6">
                @include('layouts.partials.flash')

                @yield('content')
            </main>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
