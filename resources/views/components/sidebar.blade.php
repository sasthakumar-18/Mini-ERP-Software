@props([
    'canSell' => false,
    'canManageOperations' => false,
    'canManageCompaniesAndUsers' => false,
])

@php
    $groups = [
        [
            'id' => 'sales',
            'label' => 'Sales',
            'items' => [
                ['label' => 'Customers', 'route' => 'customers.index', 'active' => 'customers.*', 'visible' => $canSell],
                ['label' => 'Sales Invoice', 'route' => 'sales.invoices.index', 'active' => 'sales.invoices.*', 'visible' => $canSell],
                ['label' => 'Sales Receipts', 'route' => 'sales.receipts.index', 'active' => 'sales.receipts.*', 'visible' => $canManageOperations],
                ['label' => 'Credit Notes', 'route' => 'sales.credit-notes.index', 'active' => 'sales.credit-notes.*', 'visible' => $canManageOperations],
            ],
        ],
        [
            'id' => 'purchase',
            'label' => 'Purchase',
            'items' => [
                ['label' => 'Purchase Invoice', 'route' => 'purchases.invoices.index', 'active' => 'purchases.invoices.*', 'visible' => $canManageOperations],
                ['label' => 'Vendors', 'route' => 'vendors.index', 'active' => 'vendors.*', 'visible' => $canManageOperations],
                ['label' => 'Debit Notes', 'route' => 'purchases.debit-notes.index', 'active' => 'purchases.debit-notes.*', 'visible' => $canManageOperations],
                ['label' => 'Purchase Receipts', 'route' => 'purchases.receipts.index', 'active' => 'purchases.receipts.*', 'visible' => $canManageOperations],
            ],
        ],
        [
            'id' => 'products',
            'label' => 'Products',
            'items' => [
                ['label' => 'Products', 'route' => 'products.index', 'active' => 'products.*', 'visible' => $canManageOperations],
                ['label' => 'Inventory', 'route' => 'inventory.index', 'active' => 'inventory.*', 'visible' => $canSell],
            ],
        ],
        [
            'id' => 'administration',
            'label' => 'Administration',
            'items' => [
                ['label' => 'Users', 'route' => 'users.index', 'active' => 'users.*', 'visible' => $canManageCompaniesAndUsers],
                ['label' => 'Companies', 'route' => 'companies.index', 'active' => 'companies.*', 'visible' => $canManageCompaniesAndUsers],
            ],
        ],
    ];

    $linkClass = function (bool $active): string {
        return 'rounded-md px-3 py-2 text-sm font-medium outline-none focus:ring-2 focus:ring-teal-400 '.($active ? 'bg-teal-500 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white');
    };
@endphp

<nav class="flex flex-1 flex-col gap-1 overflow-y-auto p-3" data-sidebar-nav>
    @if ($canSell)
        @php
            $dashboardActive = request()->routeIs('dashboard');
        @endphp
        <a
            href="{{ route('dashboard') }}"
            class="{{ $linkClass($dashboardActive) }}"
            @if ($dashboardActive) aria-current="page" @endif
        >
            Dashboard
        </a>
    @endif

    @foreach ($groups as $group)
        @php
            $visibleItems = array_values(array_filter($group['items'], fn (array $item): bool => $item['visible']));
            $groupActive = collect($visibleItems)->contains(fn (array $item): bool => request()->routeIs($item['active']));
        @endphp

        @continue($visibleItems === [])

        <div data-sidebar-group>
            <button
                type="button"
                class="flex w-full items-center justify-between rounded-md px-3 py-2 text-left text-sm font-medium outline-none focus:ring-2 focus:ring-teal-400 {{ $groupActive ? 'bg-slate-800 text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white' }}"
                data-sidebar-group-toggle
                aria-controls="sidebar-group-{{ $group['id'] }}"
                aria-expanded="{{ $groupActive ? 'true' : 'false' }}"
            >
                <span>{{ $group['label'] }}</span>
                <span
                    class="text-xs transition-transform {{ $groupActive ? 'rotate-90' : '' }}"
                    data-sidebar-group-chevron
                    aria-hidden="true"
                >▸</span>
            </button>

            <div
                id="sidebar-group-{{ $group['id'] }}"
                class="mt-1 flex flex-col gap-1 pl-3 {{ $groupActive ? '' : 'hidden' }}"
                data-sidebar-group-panel
            >
                @foreach ($visibleItems as $item)
                    @php
                        $active = request()->routeIs($item['active']);
                    @endphp
                    <a
                        href="{{ route($item['route']) }}"
                        class="{{ $linkClass($active) }}"
                        @if ($active) aria-current="page" @endif
                    >
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </div>
        </div>
    @endforeach

    @if ($canManageOperations)
        @php
            $reportsActive = request()->routeIs('reports.*');
        @endphp
        <a
            href="{{ route('reports.index') }}"
            class="{{ $linkClass($reportsActive) }}"
            @if ($reportsActive) aria-current="page" @endif
        >
            Reports
        </a>
    @endif
</nav>
