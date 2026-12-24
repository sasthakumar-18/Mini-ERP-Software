<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\ReceiptStatus;
use App\Exceptions\InvalidReceiptException;
use App\Http\Requests\AllocateSalesReceiptRequest;
use App\Http\Requests\CancelSalesReceiptRequest;
use App\Http\Requests\CreateSalesReceiptRequest;
use App\Http\Requests\IndexSalesReceiptRequest;
use App\Http\Requests\SalesReceiptOpenInvoicesRequest;
use App\Http\Requests\StoreSalesReceiptRequest;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Models\SalesReceipt;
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

class SalesReceiptController extends Controller
{
    public function index(IndexSalesReceiptRequest $request): View
    {
        $filters = $request->listFilters();
        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'ui' => ReceiptUi::sales(),
            'receipts' => $this->receiptListQuery($filters)
                ->with(['customer' => fn ($query) => $query->withTrashed()])
                ->paginate($filters['per_page'])
                ->withQueryString(),
            'totals' => $this->receiptListTotals($filters),
            'filters' => $filters,
            'parties' => $customers,
            'statuses' => collect(ReceiptStatus::cases())->mapWithKeys(
                fn (ReceiptStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['customer_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'receipts.index', 'receipts.partials.results', $data);
    }

    public function create(CreateSalesReceiptRequest $request): View
    {
        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        $invoice = $request->validated('invoice_id')
            ? SalesInvoice::query()->find($request->validated('invoice_id'))
            : null;
        $customerId = $request->validated('customer_id') ?: $invoice?->customer_id;
        $customer = $customerId ? Customer::query()->find($customerId) : null;

        if ($invoice && $customer && $invoice->customer_id !== $customer->id) {
            $invoice = null;
        }

        $preselectedInvoiceId = null;
        $preselectedAmountPaise = null;

        if (
            $invoice
            && $customer
            && $invoice->status === DocumentStatus::Posted
            && $invoice->balance_paise > 0
        ) {
            $preselectedInvoiceId = $invoice->id;
            $preselectedAmountPaise = $invoice->balance_paise;
        }

        return view('receipts.create', [
            'ui' => ReceiptUi::sales(),
            'parties' => $customers,
            'selectedPartyId' => $customer?->id,
            'preselectedInvoiceId' => $preselectedInvoiceId,
            'preselectedAmountPaise' => $preselectedAmountPaise,
        ]);
    }

    public function openInvoices(
        SalesReceiptOpenInvoicesRequest $request,
        Customer $customer,
        ReceiptService $receipts,
    ): JsonResponse {
        $invoices = $receipts->unpaidInvoices($customer);
        $advancePaise = (int) SalesReceipt::query()
            ->where('customer_id', $customer->id)
            ->where('status', ReceiptStatus::Posted)
            ->sum('unallocated_paise');

        return response()->json([
            'party' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
            ],
            'customer' => [
                'id' => $customer->id,
                'name' => $customer->name,
                'email' => $customer->email,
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
                'credited_paise' => (int) $invoice->credited_paise,
                'settled_paise' => (int) $invoice->paid_paise + (int) $invoice->credited_paise,
                'balance_paise' => $invoice->balance_paise,
            ])->values(),
        ]);
    }

    public function store(
        StoreSalesReceiptRequest $request,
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
            'Sales receipt saved.',
            route('sales.receipts.show', $receipt),
        );
    }

    public function show(SalesReceipt $salesReceipt): View
    {
        $this->authorize('view', $salesReceipt);

        $salesReceipt->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'creator',
            'updater',
        ]);

        return view('receipts.show', [
            'ui' => ReceiptUi::sales(),
            'receipt' => $salesReceipt,
        ]);
    }

    public function allocate(SalesReceipt $salesReceipt): View|RedirectResponse
    {
        $this->authorize('allocate', $salesReceipt);

        $salesReceipt->load([
            'customer' => fn ($query) => $query->withTrashed(),
        ]);

        if ($salesReceipt->status !== ReceiptStatus::Posted) {
            return redirect()
                ->route('sales.receipts.show', $salesReceipt)
                ->with('error', 'Only posted receipts can receive advance allocations.');
        }

        if ((int) $salesReceipt->unallocated_paise <= 0) {
            return redirect()
                ->route('sales.receipts.show', $salesReceipt)
                ->with('error', 'This receipt has no unallocated advance.');
        }

        return view('receipts.allocate', [
            'ui' => ReceiptUi::sales(),
            'receipt' => $salesReceipt,
        ]);
    }

    public function storeAllocate(
        AllocateSalesReceiptRequest $request,
        SalesReceipt $salesReceipt,
        ReceiptService $receipts,
    ): RedirectResponse|JsonResponse {
        try {
            $receipts->allocateAdvance($salesReceipt, $request->allocationAttributes());
        } catch (InvalidReceiptException $exception) {
            throw ValidationException::withMessages([
                'allocations' => $exception->getMessage(),
            ]);
        }

        return $this->savedResponse(
            $request,
            'Advance allocated.',
            route('sales.receipts.show', $salesReceipt),
        );
    }

    public function cancel(
        CancelSalesReceiptRequest $request,
        SalesReceipt $salesReceipt,
        ReceiptService $receipts,
    ): RedirectResponse|JsonResponse {
        try {
            $receipts->cancel($salesReceipt, $request->validated('cancel_reason'));
        } catch (InvalidReceiptException $exception) {
            throw ValidationException::withMessages([
                'cancel_reason' => $exception->getMessage(),
            ]);
        }

        return $this->savedResponse(
            $request,
            'Sales receipt cancelled.',
            route('sales.receipts.show', $salesReceipt),
        );
    }

    public function print(SalesReceipt $salesReceipt): View
    {
        $this->authorize('view', $salesReceipt);

        $salesReceipt->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'company',
        ]);

        return view('receipts.print', [
            'ui' => ReceiptUi::sales(),
            'receipt' => $salesReceipt,
        ]);
    }

    public function pdf(SalesReceipt $salesReceipt): Response
    {
        $this->authorize('view', $salesReceipt);

        $salesReceipt->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'payments.payable',
            'company',
        ]);

        return Pdf::loadView('pdf.receipt', [
            'ui' => ReceiptUi::sales(),
            'receipt' => $salesReceipt,
            'company' => $salesReceipt->company,
        ])->setPaper('a4')->download($salesReceipt->receipt_number.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<SalesReceipt>
     */
    private function receiptListQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';

        $query = SalesReceipt::query()
            ->select('sales_receipts.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('sales_receipts.receipt_number', 'like', '%'.$search.'%')
                        ->orWhere('sales_receipts.reference', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('sales_receipts.receipt_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('sales_receipts.receipt_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('sales_receipts.status', $status))
            ->when($filters['customer_id'] ?? null, fn (Builder $query, $customerId) => $query->where('sales_receipts.customer_id', $customerId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('sales_receipts.amount_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('sales_receipts.amount_paise', '<=', $filters['max_amount_paise']));

        $sort = $filters['sort'] ?? 'receipt_date';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'receipt_number' => $query->orderBy('sales_receipts.receipt_number', $direction),
            'customer_name' => $query->orderBy(
                Customer::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('customers.id', 'sales_receipts.customer_id')
                    ->limit(1),
                $direction,
            ),
            'status' => $query->orderBy('sales_receipts.status', $direction),
            'amount' => $query->orderBy('sales_receipts.amount_paise', $direction),
            'allocated' => $query->orderBy('sales_receipts.allocated_paise', $direction),
            'unallocated' => $query->orderBy('sales_receipts.unallocated_paise', $direction),
            default => $query->orderBy('sales_receipts.receipt_date', $direction),
        };

        return $query->orderByDesc('sales_receipts.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{amount_paise: int, allocated_paise: int, unallocated_paise: int}
     */
    private function receiptListTotals(array $filters): array
    {
        $query = $this->receiptListQuery($filters)
            ->where('sales_receipts.status', '!=', ReceiptStatus::Cancelled->value);

        return [
            'amount_paise' => (int) (clone $query)->sum('sales_receipts.amount_paise'),
            'allocated_paise' => (int) (clone $query)->sum('sales_receipts.allocated_paise'),
            'unallocated_paise' => (int) (clone $query)->sum('sales_receipts.unallocated_paise'),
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
