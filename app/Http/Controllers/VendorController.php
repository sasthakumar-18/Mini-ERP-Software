<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexVendorRequest;
use App\Http\Requests\StoreVendorRequest;
use App\Http\Requests\UpdateVendorRequest;
use App\Models\Vendor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VendorController extends Controller
{
    public function index(IndexVendorRequest $request): View
    {
        $search = $request->validated('q') ?? '';

        $vendors = Vendor::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('gstin', 'like', '%'.$search.'%');
                });
            })
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('vendors.index', [
            'vendors' => $vendors,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('vendors.create');
    }

    public function store(StoreVendorRequest $request): RedirectResponse|JsonResponse
    {
        $vendor = Vendor::query()->create($request->safe()->only([
            'name',
            'email',
            'phone',
            'gstin',
            'address',
        ]));

        return $this->savedResponse(
            $request,
            'Vendor created.',
            route('vendors.show', $vendor),
        );
    }

    public function show(Vendor $vendor): View
    {
        $invoices = $vendor->purchaseInvoices()
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('vendors.show', [
            'vendor' => $vendor,
            'invoices' => $invoices,
        ]);
    }

    public function edit(Vendor $vendor): View
    {
        return view('vendors.edit', [
            'vendor' => $vendor,
        ]);
    }

    public function update(UpdateVendorRequest $request, Vendor $vendor): RedirectResponse|JsonResponse
    {
        $vendor->update($request->safe()->only([
            'name',
            'email',
            'phone',
            'gstin',
            'address',
        ]));

        return $this->savedResponse(
            $request,
            'Vendor updated.',
            route('vendors.show', $vendor),
        );
    }

    public function destroy(Request $request, Vendor $vendor): RedirectResponse|JsonResponse
    {
        $vendor->delete();

        return $this->savedResponse(
            $request,
            'Vendor deleted.',
            route('vendors.index'),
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
