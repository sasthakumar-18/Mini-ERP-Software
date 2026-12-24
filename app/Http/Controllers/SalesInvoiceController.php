<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\CancelSalesInvoiceRequest;
use App\Http\Requests\IndexSalesInvoiceRequest;
use App\Http\Requests\UpdateSalesInvoiceRequest;
use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesInvoice;
use App\Services\SalesInvoiceService;
use App\Support\CompanyAccess;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SalesInvoiceController extends Controller
{
    public function index(IndexSalesInvoiceRequest $request, SalesInvoiceService $invoices): View
    {
        $filters = $request->listFilters();
        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'invoices' => $invoices->paginateList($filters),
            'totals' => $invoices->listTotals($filters),
            'filters' => $filters,
            'customers' => $customers,
            'statuses' => collect(DocumentStatus::cases())->mapWithKeys(
                fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'paymentStatuses' => collect(PaymentStatus::cases())->mapWithKeys(
                fn (PaymentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['payment_status'],
                $filters['customer_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        if ($request->ajax() || $request->headers->get('X-List-Partial') === '1') {
            return view('sales.invoices.partials.results', $data);
        }

        return view('sales.invoices.index', $data);
    }

    public function export(IndexSalesInvoiceRequest $request, SalesInvoiceService $invoices): StreamedResponse
    {
        return $invoices->exportList($request->listFilters());
    }

    public function create(CompanyAccess $access): View
    {
        $this->authorize('create', SalesInvoice::class);

        $products = Product::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->orderBy('id')
            ->get([
                'id',
                'code',
                'name',
                'unit_price_paise',
                'tax_percent',
                'stock_on_hand',
            ]);

        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        return view('sales.invoices.create', [
            'products' => $products,
            'customers' => $customers,
            'canEditRate' => $access->canManageOperations(),
        ]);
    }

    public function show(SalesInvoice $salesInvoice): View
    {
        $this->authorize('view', $salesInvoice);

        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
            'payments' => fn ($query) => $query->with('receipt')->latest('paid_at')->orderByDesc('id'),
            'creator',
            'updater',
            'creditNotes' => fn ($query) => $query->latest('note_date')->orderByDesc('id'),
        ]);

        return view('sales.invoices.show', [
            'invoice' => $salesInvoice,
        ]);
    }

    public function edit(SalesInvoice $salesInvoice, CompanyAccess $access): View|RedirectResponse
    {
        $this->authorize('update', $salesInvoice);

        if (! $salesInvoice->canBeEdited()) {
            return redirect()
                ->route('sales.invoices.show', $salesInvoice)
                ->with('error', $salesInvoice->editBlockedReason());
        }

        $salesInvoice->load(['customer', 'items']);

        $productIds = $salesInvoice->items->pluck('product_id')->all();
        $itemsByProduct = $salesInvoice->items->keyBy('product_id');
        $restoreSoldStock = $salesInvoice->status === DocumentStatus::Posted;

        $products = Product::query()
            ->where(function ($query) use ($productIds): void {
                $query->where('is_active', true)
                    ->orWhereIn('id', $productIds);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'unit_price_paise', 'tax_percent', 'stock_on_hand'])
            ->map(function (Product $product) use ($itemsByProduct, $restoreSoldStock): array {
                $item = $itemsByProduct->get($product->id);

                return [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'unit_price_paise' => $item?->unit_price_paise ?? $product->unit_price_paise,
                    'tax_percent' => $item?->tax_percent ?? $product->tax_percent,
                    'stock_on_hand' => $product->stock_on_hand + ($restoreSoldStock ? (int) ($item?->quantity ?? 0) : 0),
                ];
            })
            ->values();

        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        return view('sales.invoices.edit', [
            'invoice' => $salesInvoice,
            'products' => $products,
            'customers' => $customers,
            'canEditRate' => $access->canManageOperations(),
        ]);
    }

    public function update(
        UpdateSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        SalesInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoices->updateDraft($salesInvoice, $request->invoiceAttributes());

        return $this->savedResponse(
            $request,
            'Invoice updated.',
            route('sales.invoices.show', $salesInvoice),
        );
    }

    public function cancel(
        CancelSalesInvoiceRequest $request,
        SalesInvoice $salesInvoice,
        SalesInvoiceService $invoices,
    ): RedirectResponse|JsonResponse {
        $invoices->cancel($salesInvoice, $request->validated('cancel_reason'));

        return $this->savedResponse(
            $request,
            'Invoice cancelled.',
            route('sales.invoices.show', $salesInvoice),
        );
    }

    public function print(SalesInvoice $salesInvoice): View
    {
        $this->authorize('view', $salesInvoice);

        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
            'payments',
            'company',
        ]);

        return view('sales.invoices.print', [
            'invoice' => $salesInvoice,
        ]);
    }

    public function pdf(SalesInvoice $salesInvoice): Response
    {
        $this->authorize('view', $salesInvoice);

        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
            'company',
        ]);

        return Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $salesInvoice,
            'company' => $salesInvoice->company,
        ])->setPaper('a4')->download($salesInvoice->invoice_number.'.pdf');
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
