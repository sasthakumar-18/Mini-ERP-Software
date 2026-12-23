<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Http\Requests\CancelPurchaseInvoiceRequest;
use App\Http\Requests\IndexPurchaseInvoiceRequest;
use App\Http\Requests\StorePurchaseInvoiceRequest;
use App\Http\Requests\UpdatePurchaseInvoiceRequest;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\Vendor;
use App\Services\PurchaseInvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PurchaseInvoiceController extends Controller
{
    public function index(IndexPurchaseInvoiceRequest $request): View
    {
        $search = $request->validated('q') ?? '';

        $invoices = PurchaseInvoice::query()
            ->with(['vendor' => fn ($query) => $query->withTrashed()])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhere('vendor_bill_number', 'like', '%'.$search.'%')
                        ->orWhereHas('vendor', function ($query) use ($search): void {
                            $query->withTrashed()
                                ->where('name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchases.invoices.index', [
            'invoices' => $invoices,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('purchases.invoices.create', $this->formData());
    }

    public function store(
        StorePurchaseInvoiceRequest $request,
        PurchaseInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoice = $invoices->createDraft($request->invoiceAttributes());

        return $this->savedResponse(
            $request,
            'Purchase invoice saved as draft.',
            route('purchases.invoices.show', $invoice),
        );
    }

    public function show(PurchaseInvoice $purchaseInvoice): View
    {
        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
        ]);

        return view('purchases.invoices.show', [
            'invoice' => $purchaseInvoice,
        ]);
    }

    public function edit(PurchaseInvoice $purchaseInvoice): View|RedirectResponse
    {
        if ($purchaseInvoice->status !== DocumentStatus::Draft) {
            return redirect()
                ->route('purchases.invoices.show', $purchaseInvoice)
                ->with('error', 'Only draft invoices can be edited.');
        }

        $purchaseInvoice->load(['vendor', 'items']);

        return view('purchases.invoices.edit', [
            'invoice' => $purchaseInvoice,
            ...$this->formData($purchaseInvoice),
        ]);
    }

    public function update(
        UpdatePurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        PurchaseInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoices->updateDraft($purchaseInvoice, $request->invoiceAttributes());

        return $this->savedResponse(
            $request,
            'Purchase invoice updated.',
            route('purchases.invoices.show', $purchaseInvoice),
        );
    }

    public function post(
        Request $request,
        PurchaseInvoice $purchaseInvoice,
        PurchaseInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoices->post($purchaseInvoice);

        return $this->savedResponse(
            $request,
            'Purchase invoice posted.',
            route('purchases.invoices.show', $purchaseInvoice),
        );
    }

    public function cancel(
        CancelPurchaseInvoiceRequest $request,
        PurchaseInvoice $purchaseInvoice,
        PurchaseInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoices->cancel($purchaseInvoice, $request->validated('cancel_reason'));

        return $this->savedResponse(
            $request,
            'Purchase invoice cancelled.',
            route('purchases.invoices.show', $purchaseInvoice),
        );
    }

    public function print(PurchaseInvoice $purchaseInvoice): View
    {
        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
        ]);

        return view('purchases.invoices.print', [
            'invoice' => $purchaseInvoice,
        ]);
    }

    public function pdf(PurchaseInvoice $purchaseInvoice): Response
    {
        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
        ]);

        return Pdf::loadView('pdf.purchase-invoice', [
            'invoice' => $purchaseInvoice,
        ])->setPaper('a4')->download($purchaseInvoice->invoice_number.'.pdf');
    }

    /**
     * @return array{vendors: Collection<int, Vendor>, products: Collection<int, Product>}
     */
    private function formData(?PurchaseInvoice $invoice = null): array
    {
        $productIds = $invoice?->items->pluck('product_id')->all() ?? [];

        return [
            'vendors' => Vendor::query()->orderBy('name')->orderBy('id')->get(['id', 'name']),
            'products' => Product::query()
                ->where(function ($query) use ($productIds): void {
                    $query->where('is_active', true)
                        ->orWhereIn('id', $productIds);
                })
                ->orderBy('name')
                ->orderBy('id')
                ->get(['id', 'code', 'name', 'tax_percent']),
        ];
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
