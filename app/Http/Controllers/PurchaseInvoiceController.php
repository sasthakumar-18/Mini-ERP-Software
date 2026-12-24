<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\CancelPurchaseInvoiceRequest;
use App\Http\Requests\IndexPurchaseInvoiceRequest;
use App\Http\Requests\StorePurchaseInvoiceRequest;
use App\Http\Requests\UpdatePurchaseInvoiceRequest;
use App\Models\Product;
use App\Models\PurchaseInvoice;
use App\Models\Vendor;
use App\Services\PartyStatementService;
use App\Services\PurchaseInvoiceService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PurchaseInvoiceController extends Controller
{
    public function index(IndexPurchaseInvoiceRequest $request): View
    {
        $filters = $request->listFilters();
        $vendors = Vendor::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'invoices' => $this->purchaseInvoiceListQuery($filters)
                ->with(['vendor' => fn ($query) => $query->withTrashed()])
                ->paginate($filters['per_page'])
                ->withQueryString(),
            'totals' => $this->purchaseInvoiceListTotals($filters),
            'filters' => $filters,
            'vendors' => $vendors,
            'statuses' => collect(DocumentStatus::cases())->mapWithKeys(
                fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'paymentStatuses' => collect(PaymentStatus::cases())->mapWithKeys(
                fn (PaymentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['payment_status'],
                $filters['vendor_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'purchases.invoices.index', 'purchases.invoices.partials.results', $data);
    }

    public function create(): View
    {
        $this->authorize('create', PurchaseInvoice::class);

        return view('purchases.invoices.create', $this->formData());
    }

    public function vendorOutstanding(Vendor $vendor, PartyStatementService $statements): JsonResponse
    {
        $this->authorize('create', PurchaseInvoice::class);

        return response()->json($statements->vendorBalances($vendor));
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
        $this->authorize('view', $purchaseInvoice);

        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
            'payments' => fn ($query) => $query->with('receipt')->latest('paid_at')->orderByDesc('id'),
            'debitNotes' => fn ($query) => $query->latest('note_date')->orderByDesc('id'),
            'creator',
            'updater',
        ]);

        return view('purchases.invoices.show', [
            'invoice' => $purchaseInvoice,
        ]);
    }

    public function edit(PurchaseInvoice $purchaseInvoice): View|RedirectResponse
    {
        $this->authorize('update', $purchaseInvoice);

        if (! $purchaseInvoice->canBeEdited()) {
            return redirect()
                ->route('purchases.invoices.show', $purchaseInvoice)
                ->with('error', $purchaseInvoice->editBlockedReason());
        }

        $purchaseInvoice->load(['vendor', 'items']);

        $formData = $this->formData($purchaseInvoice);
        $itemsByProduct = $purchaseInvoice->items->keyBy('product_id');

        $formData['products'] = $formData['products']
            ->map(function (Product $product) use ($itemsByProduct): array {
                $item = $itemsByProduct->get($product->id);

                return [
                    'id' => $product->id,
                    'code' => $product->code,
                    'name' => $product->name,
                    'tax_percent' => $item?->tax_percent ?? $product->tax_percent,
                    'stock_on_hand' => $product->stock_on_hand,
                    'unit_cost_paise' => $item?->unit_cost_paise ?? 0,
                ];
            })
            ->values();

        return view('purchases.invoices.edit', [
            'invoice' => $purchaseInvoice,
            ...$formData,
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
        $this->authorize('update', $purchaseInvoice);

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
        $this->authorize('view', $purchaseInvoice);

        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
            'company',
        ]);

        return view('purchases.invoices.print', [
            'invoice' => $purchaseInvoice,
        ]);
    }

    public function pdf(PurchaseInvoice $purchaseInvoice): Response
    {
        $this->authorize('view', $purchaseInvoice);

        $purchaseInvoice->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'items',
            'company',
        ]);

        return Pdf::loadView('pdf.purchase-invoice', [
            'invoice' => $purchaseInvoice,
            'company' => $purchaseInvoice->company,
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
                ->get(['id', 'code', 'name', 'tax_percent', 'stock_on_hand']),
        ];
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseInvoice>
     */
    private function purchaseInvoiceListQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';

        $query = PurchaseInvoice::query()
            ->select('purchase_invoices.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('purchase_invoices.invoice_number', 'like', '%'.$search.'%')
                        ->orWhere('purchase_invoices.vendor_bill_number', 'like', '%'.$search.'%')
                        ->orWhereHas('vendor', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where('name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('purchase_invoices.invoice_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('purchase_invoices.invoice_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('purchase_invoices.status', $status))
            ->when($filters['payment_status'] ?? null, fn (Builder $query, $paymentStatus) => $query->where('purchase_invoices.payment_status', $paymentStatus))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, $vendorId) => $query->where('purchase_invoices.vendor_id', $vendorId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('purchase_invoices.grand_total_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('purchase_invoices.grand_total_paise', '<=', $filters['max_amount_paise']));

        $sort = $filters['sort'] ?? 'invoice_date';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'invoice_number' => $query->orderBy('purchase_invoices.invoice_number', $direction),
            'vendor_bill_number' => $query->orderBy('purchase_invoices.vendor_bill_number', $direction),
            'vendor_name' => $query->orderBy(
                Vendor::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('vendors.id', 'purchase_invoices.vendor_id')
                    ->limit(1),
                $direction,
            ),
            'status' => $query->orderBy('purchase_invoices.status', $direction),
            'grand_total' => $query->orderBy('purchase_invoices.grand_total_paise', $direction),
            default => $query->orderBy('purchase_invoices.invoice_date', $direction),
        };

        return $query->orderByDesc('purchase_invoices.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{subtotal_paise: int, grand_total_paise: int}
     */
    private function purchaseInvoiceListTotals(array $filters): array
    {
        $query = $this->purchaseInvoiceListQuery($filters)
            ->where('purchase_invoices.status', '!=', DocumentStatus::Cancelled->value);

        return [
            'subtotal_paise' => (int) (clone $query)->sum('purchase_invoices.subtotal_paise'),
            'grand_total_paise' => (int) (clone $query)->sum('purchase_invoices.grand_total_paise'),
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
