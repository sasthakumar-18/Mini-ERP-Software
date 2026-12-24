<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexCustomerRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use App\Services\PartyStatementService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CustomerController extends Controller
{
    public function index(IndexCustomerRequest $request): View
    {
        $filters = $request->listFilters();
        $search = $filters['q'];

        $customers = Customer::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['has_phone'] === 'yes', fn ($query) => $query->whereNotNull('phone')->where('phone', '!=', ''))
            ->when($filters['has_phone'] === 'no', function ($query): void {
                $query->where(function ($query): void {
                    $query->whereNull('phone')->orWhere('phone', '');
                });
            })
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return $this->listView($request, 'customers.index', 'customers.partials.results', [
            'customers' => $customers,
            'filters' => $filters,
            'activeFilterCount' => $filters['has_phone'] ? 1 : 0,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Customer::class);

        return view('customers.create');
    }

    public function store(StoreCustomerRequest $request): RedirectResponse|JsonResponse
    {
        $customer = Customer::query()->create($request->safe()->only([
            'name',
            'email',
            'phone',
            'address',
        ]));

        return $this->savedResponse(
            $request,
            'Customer created.',
            route('customers.show', $customer),
        );
    }

    public function show(Customer $customer, PartyStatementService $statements): View
    {
        $this->authorize('view', $customer);

        $customer->load(['creator', 'updater']);

        $orders = $customer->salesInvoices()
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('customers.show', [
            'customer' => $customer,
            'orders' => $orders,
            'balances' => $statements->customerBalances($customer),
            'statement' => $statements->customerStatement($customer),
        ]);
    }

    public function exportStatement(Customer $customer, PartyStatementService $statements): StreamedResponse
    {
        $this->authorize('view', $customer);

        return $statements->exportCustomerStatement($customer);
    }

    public function edit(Customer $customer): View
    {
        $this->authorize('update', $customer);

        return view('customers.edit', [
            'customer' => $customer,
        ]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $customer->update($request->safe()->only([
            'name',
            'email',
            'phone',
            'address',
        ]));

        return $this->savedResponse(
            $request,
            'Customer updated.',
            route('customers.show', $customer),
        );
    }

    public function destroy(Request $request, Customer $customer): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $customer);

        $customer->delete();

        return $this->savedResponse(
            $request,
            'Customer deleted.',
            route('customers.index'),
        );
    }

    private function savedResponse(Request $request, string $message, string $redirect): RedirectResponse|JsonResponse
    {
        if ($request->expectsJson()) {
            $request->session()->flash('success', $message);

            return response()->json([
                'message' => $message,
                'redirect' => $redirect,
            ]);
        }

        return redirect()->to($redirect)->with('success', $message);
    }
}
