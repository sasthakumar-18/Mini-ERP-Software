<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\ReceiptStatus;
use App\Exceptions\InvalidReceiptException;
use App\Http\Requests\AllocatePurchaseReceiptRequest;
use App\Http\Requests\CancelPurchaseReceiptRequest;
use App\Http\Requests\CreatePurchaseReceiptRequest;
use App\Http\Requests\IndexPurchaseReceiptRequest;
use App\Http\Requests\PurchaseReceiptOpenInvoicesRequest;
use App\Http\Requests\StorePurchaseReceiptRequest;
use App\Models\PurchaseInvoice;
use App\Models\PurchaseReceipt;
use App\Models\Vendor;
use App\Services\ReceiptService;
use App\Support\ReceiptUi;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class PurchaseReceiptController extends Controller
{
    public function index(IndexPurchaseReceiptRequest $request): View
    {
        $filters = $request->listFilters();
        $vendors = Vendor::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'ui' => ReceiptUi::purchases(),
            'receipts' => $this->receiptListQuery($filters)
                ->with(['vendor' => fn ($query) => $query->withTrashed()])
                ->paginate($filters['per_page'])
                ->withQueryString(),
            'totals' => $this->receiptListTotals($filters),
            'filters' => $filters,
            'parties' => $vendors,
            'statuses' => collect(ReceiptStatus::cases())->mapWithKeys(
                fn (ReceiptStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['vendor_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'receipts.index', 'receipts.partials.results', $data);
    }

    public function create(CreatePurchaseReceiptRequest $request): View
    {
        $vendors = Vendor::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        $invoice = $request->validated('invoice_id')
            ? PurchaseInvoice::query()->find($request->validated('invoice_id'))
            : null;
        $vendorId = $request->validated('vendor_id') ?: $invoice?->vendor_id;
        $vendor = $vendorId ? Vendor::query()->find($vendorId) : null;

        if ($invoice && $vendor && $invoice->vendor_id !== $vendor->id) {
            $invoice = null;
        }

        $preselectedInvoiceId = null;
        $preselectedAmountPaise = null;

        if (
            $invoice
            && $vendor
            && $invoice->status === DocumentStatus::Posted
            && $invoice->balance_paise > 0
        ) {
            $preselectedInvoiceId = $invoice->id;
            $preselectedAmountPaise = $invoice->balance_paise;
        }

        return view('receipts.create', [
            'ui' => ReceiptUi::purchases(),
            'parties' => $vendors,
            'selectedPartyId' => $vendor?->id,
            'preselectedInvoiceId' => $preselectedInvoiceId,
            'preselectedAmountPaise' => $preselectedAmountPaise,
        ]);
    }

    public function openInvoices(
        PurchaseReceiptOpenInvoicesRequest $request,
        Vendor $vendor,
        ReceiptService $receipts,
    ): JsonResponse {
        $invoices = $receipts->unpaidInvoices($vendor);
        $advancePaise = (int) PurchaseReceipt::query()
            ->where('vendor_id', $vendor->id)
            ->where('status', ReceiptStatus::Posted)
            ->sum('unallocated_paise');

        return response()->json([
            'party' => [
                'id' => $vendor->id,
                'name' => $vendor->name,
                'email' => $vendor->email,
            ],
            'outstanding_paise' => (int) $invoices->sum(fn ($invoice): int => $invoice->balance_paise),
            'advance_paise' => $advancePaise,
            'invoices' => $invoices->map(fn ($invoice): array => [
                'id' => $invoice->id,
                'invoice_number' => $invoice->invoice_number,
                'invoice_date' => $invoice->invoice_date?->toDateString(),
                'due_date' => $invoice->due_date?->toDateString(),
                'days_overdue' => (int) $invoice->getAttribute('days_overdue'),
                'grand_total_paise' => (int) $invoice->grand_total_paise,
                'paid_paise' => (int) $invoice->paid_paise,
                'debited_paise' => (int) $invoice->debited_paise,
                'settled_paise' => (int) $invoice->paid_paise + (int) $invoice->debited_paise,
                'balance_paise' => $invoice->balance_paise,
            ])->values(),
        ]);
    }

    public function store(
        StorePurchaseReceiptRequest $request,
        ReceiptService $receipts,
    ): RedirectResponse|JsonResponse {
        try {
            $receipt = $receipts->create($request->receiptAttributes());
        } catch (InvalidReceiptException $exception) {
            throw ValidationException::withMessages([
                'allocations' => $exception->getMessage(),
            ]);
        }

        return $this->savedResponse(
            $request,
            'Purchase receipt saved.',
            route('purchases.receipts.show', $receipt),
        );
    }

    public function show(PurchaseReceipt $purchaseReceipt): View
    {
        $this->authorize('view', $purchaseReceipt);

        $purchaseReceipt->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'creator',
            'updater',
        ]);

        return view('receipts.show', [
            'ui' => ReceiptUi::purchases(),
            'receipt' => $purchaseReceipt,
        ]);
    }

    public function allocate(PurchaseReceipt $purchaseReceipt): View|RedirectResponse
    {
        $this->authorize('allocate', $purchaseReceipt);

        $purchaseReceipt->load([
            'vendor' => fn ($query) => $query->withTrashed(),
        ]);

        if ($purchaseReceipt->status !== ReceiptStatus::Posted) {
            return redirect()
                ->route('purchases.receipts.show', $purchaseReceipt)
                ->with('error', 'Only posted receipts can receive advance allocations.');
        }

        if ((int) $purchaseReceipt->unallocated_paise <= 0) {
            return redirect()
                ->route('purchases.receipts.show', $purchaseReceipt)
                ->with('error', 'This receipt has no unallocated advance.');
        }

        return view('receipts.allocate', [
            'ui' => ReceiptUi::purchases(),
            'receipt' => $purchaseReceipt,
        ]);
    }

    public function storeAllocate(
        AllocatePurchaseReceiptRequest $request,
        PurchaseReceipt $purchaseReceipt,
        ReceiptService $receipts,
    ): RedirectResponse|JsonResponse {
        try {
            $receipts->allocateAdvance($purchaseReceipt, $request->allocationAttributes());
        } catch (InvalidReceiptException $exception) {
            throw ValidationException::withMessages([
                'allocations' => $exception->getMessage(),
            ]);
        }

        return $this->savedResponse(
            $request,
            'Advance allocated.',
            route('purchases.receipts.show', $purchaseReceipt),
        );
    }

    public function cancel(
        CancelPurchaseReceiptRequest $request,
        PurchaseReceipt $purchaseReceipt,
        ReceiptService $receipts,
    ): RedirectResponse|JsonResponse {
        try {
            $receipts->cancel($purchaseReceipt, $request->validated('cancel_reason'));
        } catch (InvalidReceiptException $exception) {
            throw ValidationException::withMessages([
                'cancel_reason' => $exception->getMessage(),
            ]);
        }

        return $this->savedResponse(
            $request,
            'Purchase receipt cancelled.',
            route('purchases.receipts.show', $purchaseReceipt),
        );
    }

    public function print(PurchaseReceipt $purchaseReceipt): View
    {
        $this->authorize('view', $purchaseReceipt);

        $purchaseReceipt->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'company',
        ]);

        return view('receipts.print', [
            'ui' => ReceiptUi::purchases(),
            'receipt' => $purchaseReceipt,
        ]);
    }

    public function pdf(PurchaseReceipt $purchaseReceipt): Response
    {
        $this->authorize('view', $purchaseReceipt);

        $purchaseReceipt->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'company',
        ]);

        return Pdf::loadView('pdf.receipt', [
            'ui' => ReceiptUi::purchases(),
            'receipt' => $purchaseReceipt,
            'company' => $purchaseReceipt->company,
        ])->setPaper('a4')->download($purchaseReceipt->receipt_number.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<PurchaseReceipt>
     */
    private function receiptListQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';

        $query = PurchaseReceipt::query()
            ->select('purchase_receipts.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('purchase_receipts.receipt_number', 'like', '%'.$search.'%')
                        ->orWhere('purchase_receipts.reference', 'like', '%'.$search.'%')
                        ->orWhereHas('vendor', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('purchase_receipts.receipt_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('purchase_receipts.receipt_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('purchase_receipts.status', $status))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, $vendorId) => $query->where('purchase_receipts.vendor_id', $vendorId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('purchase_receipts.amount_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('purchase_receipts.amount_paise', '<=', $filters['max_amount_paise']));

        $sort = $filters['sort'] ?? 'receipt_date';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'receipt_number' => $query->orderBy('purchase_receipts.receipt_number', $direction),
            'vendor_name' => $query->orderBy(
                Vendor::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('vendors.id', 'purchase_receipts.vendor_id')
                    ->limit(1),
                $direction,
            ),
            'status' => $query->orderBy('purchase_receipts.status', $direction),
            'amount' => $query->orderBy('purchase_receipts.amount_paise', $direction),
            'allocated' => $query->orderBy('purchase_receipts.allocated_paise', $direction),
            'unallocated' => $query->orderBy('purchase_receipts.unallocated_paise', $direction),
            default => $query->orderBy('purchase_receipts.receipt_date', $direction),
        };

        return $query->orderByDesc('purchase_receipts.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{amount_paise: int, allocated_paise: int, unallocated_paise: int}
     */
    private function receiptListTotals(array $filters): array
    {
        $query = $this->receiptListQuery($filters)
            ->where('purchase_receipts.status', '!=', ReceiptStatus::Cancelled->value);

        return [
            'amount_paise' => (int) (clone $query)->sum('purchase_receipts.amount_paise'),
            'allocated_paise' => (int) (clone $query)->sum('purchase_receipts.allocated_paise'),
            'unallocated_paise' => (int) (clone $query)->sum('purchase_receipts.unallocated_paise'),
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
