<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\CustomerOrdersRequest;
use App\Http\Requests\Api\LookupCustomerRequest;
use App\Http\Resources\CustomerResource;
use App\Http\Resources\SalesInvoiceResource;
use App\Models\Customer;
use App\Services\PartyStatementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CustomerController extends Controller
{
    public function lookup(LookupCustomerRequest $request): CustomerResource
    {
        $customer = Customer::query()
            ->where('email', $request->validated('email'))
            ->firstOrFail();

        return new CustomerResource($customer);
    }

    public function orders(CustomerOrdersRequest $request): AnonymousResourceCollection
    {
        $customer = Customer::query()
            ->where('email', $request->validated('email'))
            ->firstOrFail();

        $orders = $customer->salesInvoices()
            ->with(['customer', 'items', 'payments'])
            ->latest()
            ->orderByDesc('id')
            ->paginate();

        return SalesInvoiceResource::collection($orders);
    }

    public function outstanding(CustomerOrdersRequest $request, PartyStatementService $statements): JsonResponse
    {
        $customer = Customer::query()
            ->where('email', $request->validated('email'))
            ->firstOrFail();

        return response()->json($statements->customerBalances($customer));
    }
}
