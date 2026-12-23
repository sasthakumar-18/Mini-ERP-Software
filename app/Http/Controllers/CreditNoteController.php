<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Http\Requests\CancelCreditNoteRequest;
use App\Http\Requests\CreateCreditNoteRequest;
use App\Http\Requests\IndexCreditNoteRequest;
use App\Http\Requests\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\SalesInvoice;
use App\Services\CreditNoteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CreditNoteController extends Controller
{
    public function index(IndexCreditNoteRequest $request): View
    {
        $filters = $request->listFilters();
        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'notes' => $this->creditNoteListQuery($filters)
                ->with([
                    'customer' => fn ($query) => $query->withTrashed(),
                    'salesInvoice',
                ])
                ->paginate($filters['per_page'])
                ->withQueryString(),
            'totals' => $this->creditNoteListTotals($filters),
            'filters' => $filters,
            'customers' => $customers,
            'statuses' => collect(DocumentStatus::cases())->mapWithKeys(
                fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['customer_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'sales.credit-notes.index', 'sales.credit-notes.partials.results', $data);
    }

    public function create(CreateCreditNoteRequest $request, CreditNoteService $notes): View
    {
        $invoiceId = $request->validated('sales_invoice_id');
        $invoiceId = $invoiceId !== null ? (int) $invoiceId : null;
        $invoice = null;
        $remaining = [];

        if ($invoiceId !== null) {
            $invoice = SalesInvoice::query()
                ->with([
                    'customer' => fn ($query) => $query->withTrashed(),
                    'items',
                ])
                ->whereKey($invoiceId)
                ->where('status', DocumentStatus::Posted)
                ->firstOrFail();

            $remaining = $notes->remainingQuantities($invoice);
        }

        $invoices = SalesInvoice::query()
            ->with(['customer' => fn ($query) => $query->withTrashed()])
            ->where('status', DocumentStatus::Posted)
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->get();

        return view('sales.credit-notes.create', [
            'invoices' => $invoices,
            'invoice' => $invoice,
            'remaining' => $remaining,
        ]);
    }

    public function store(
        StoreCreditNoteRequest $request,
        CreditNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $note = $notes->createDraft($request->noteAttributes());

        return $this->savedResponse(
            $request,
            'Credit note saved as draft.',
            route('sales.credit-notes.show', $note),
        );
    }

    public function show(CreditNote $creditNote): View
    {
        $this->authorize('view', $creditNote);

        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
            'creator',
            'updater',
        ]);

        return view('sales.credit-notes.show', [
            'note' => $creditNote,
        ]);
    }

    public function post(
        Request $request,
        CreditNote $creditNote,
        CreditNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $this->authorize('update', $creditNote);

        $notes->post($creditNote);

        return $this->savedResponse(
            $request,
            'Credit note posted.',
            route('sales.credit-notes.show', $creditNote),
        );
    }

    public function cancel(
        CancelCreditNoteRequest $request,
        CreditNote $creditNote,
        CreditNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $notes->cancel($creditNote, $request->validated('cancel_reason'));

        return $this->savedResponse(
            $request,
            'Credit note cancelled.',
            route('sales.credit-notes.show', $creditNote),
        );
    }

    public function print(CreditNote $creditNote): View
    {
        $this->authorize('view', $creditNote);

        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
            'company',
        ]);

        return view('sales.credit-notes.print', [
            'note' => $creditNote,
        ]);
    }

    public function pdf(CreditNote $creditNote): Response
    {
        $this->authorize('view', $creditNote);

        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
            'company',
        ]);

        return Pdf::loadView('pdf.credit-note', [
            'note' => $creditNote,
            'company' => $creditNote->company,
        ])->setPaper('a4')->download($creditNote->note_number.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<CreditNote>
     */
    private function creditNoteListQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';

        $query = CreditNote::query()
            ->select('credit_notes.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('credit_notes.note_number', 'like', '%'.$search.'%')
                        ->orWhereHas('salesInvoice', function (Builder $query) use ($search): void {
                            $query->where('invoice_number', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('customer', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where(function (Builder $query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('credit_notes.note_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('credit_notes.note_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('credit_notes.status', $status))
            ->when($filters['customer_id'] ?? null, fn (Builder $query, $customerId) => $query->where('credit_notes.customer_id', $customerId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('credit_notes.total_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('credit_notes.total_paise', '<=', $filters['max_amount_paise']));

        $sort = $filters['sort'] ?? 'note_date';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'note_number' => $query->orderBy('credit_notes.note_number', $direction),
            'invoice_number' => $query->orderBy(
                SalesInvoice::query()
                    ->select('invoice_number')
                    ->whereColumn('sales_invoices.id', 'credit_notes.sales_invoice_id')
                    ->limit(1),
                $direction,
            ),
            'customer_name' => $query->orderBy(
                Customer::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('customers.id', 'credit_notes.customer_id')
                    ->limit(1),
                $direction,
            ),
            'status' => $query->orderBy('credit_notes.status', $direction),
            'total' => $query->orderBy('credit_notes.total_paise', $direction),
            default => $query->orderBy('credit_notes.note_date', $direction),
        };

        return $query->orderByDesc('credit_notes.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{subtotal_paise: int, total_paise: int}
     */
    private function creditNoteListTotals(array $filters): array
    {
        $query = $this->creditNoteListQuery($filters)
            ->where('credit_notes.status', '!=', DocumentStatus::Cancelled->value);

        return [
            'subtotal_paise' => (int) (clone $query)->sum('credit_notes.subtotal_paise'),
            'total_paise' => (int) (clone $query)->sum('credit_notes.total_paise'),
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
