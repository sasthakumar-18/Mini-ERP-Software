<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexCustomerRequest;
use App\Http\Requests\StoreCustomerRequest;
use App\Http\Requests\UpdateCustomerRequest;
use App\Models\Customer;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class CustomerController extends Controller
{
    public function index(IndexCustomerRequest $request): View
    {
        $search = $request->validated('q') ?? '';

        $customers = Customer::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('customers.index', [
            'customers' => $customers,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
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

    public function show(Customer $customer): View
    {
        $orders = $customer->salesInvoices()
            ->latest()
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('customers.show', [
            'customer' => $customer,
            'orders' => $orders,
        ]);
    }

    public function edit(Customer $customer): View
    {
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
