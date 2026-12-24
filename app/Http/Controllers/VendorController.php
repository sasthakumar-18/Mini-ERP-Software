<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexVendorRequest;
use App\Http\Requests\StoreVendorRequest;
use App\Http\Requests\UpdateVendorRequest;
use App\Models\Vendor;
use App\Services\PartyStatementService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class VendorController extends Controller
{
    public function index(IndexVendorRequest $request): View
    {
        $filters = $request->listFilters();
        $search = $filters['q'];

        $vendors = Vendor::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%')
                        ->orWhere('gstin', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['has_gstin'] === 'yes', fn ($query) => $query->whereNotNull('gstin')->where('gstin', '!=', ''))
            ->when($filters['has_gstin'] === 'no', function ($query): void {
                $query->where(function ($query): void {
                    $query->whereNull('gstin')->orWhere('gstin', '');
                });
            })
            ->orderBy($filters['sort'], $filters['direction'])
            ->orderBy('id')
            ->paginate($filters['per_page'])
            ->withQueryString();

        return $this->listView($request, 'vendors.index', 'vendors.partials.results', [
            'vendors' => $vendors,
            'filters' => $filters,
            'activeFilterCount' => $filters['has_gstin'] ? 1 : 0,
        ]);
    }

    public function create(): View
    {
        $this->authorize('create', Vendor::class);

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

    public function show(Vendor $vendor, PartyStatementService $statements): View
    {
        $this->authorize('view', $vendor);

        $vendor->load(['creator', 'updater']);

        $invoices = $vendor->purchaseInvoices()
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('vendors.show', [
            'vendor' => $vendor,
            'invoices' => $invoices,
            'balances' => $statements->vendorBalances($vendor),
            'statement' => $statements->vendorStatement($vendor),
        ]);
    }

    public function exportStatement(Vendor $vendor, PartyStatementService $statements): StreamedResponse
    {
        $this->authorize('view', $vendor);

        return $statements->exportVendorStatement($vendor);
    }

    public function edit(Vendor $vendor): View
    {
        $this->authorize('update', $vendor);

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
        $this->authorize('delete', $vendor);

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
