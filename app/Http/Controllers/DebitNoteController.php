<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Http\Requests\CancelDebitNoteRequest;
use App\Http\Requests\CreateDebitNoteRequest;
use App\Http\Requests\IndexDebitNoteRequest;
use App\Http\Requests\StoreDebitNoteRequest;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Models\Vendor;
use App\Services\DebitNoteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DebitNoteController extends Controller
{
    public function index(IndexDebitNoteRequest $request): View
    {
        $filters = $request->listFilters();
        $vendors = Vendor::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name']);

        $data = [
            'notes' => $this->debitNoteListQuery($filters)
                ->with([
                    'vendor' => fn ($query) => $query->withTrashed(),
                    'purchaseInvoice',
                ])
                ->paginate($filters['per_page'])
                ->withQueryString(),
            'totals' => $this->debitNoteListTotals($filters),
            'filters' => $filters,
            'vendors' => $vendors,
            'statuses' => collect(DocumentStatus::cases())->mapWithKeys(
                fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['vendor_id'],
                $filters['min_amount'] || $filters['max_amount'] ? 'amount' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'purchases.debit-notes.index', 'purchases.debit-notes.partials.results', $data);
    }

    public function create(CreateDebitNoteRequest $request, DebitNoteService $notes): View
    {
        $invoiceId = $request->validated('purchase_invoice_id');
        $invoiceId = $invoiceId !== null ? (int) $invoiceId : null;
        $invoice = null;
        $remaining = [];

        if ($invoiceId !== null) {
            $invoice = PurchaseInvoice::query()
                ->with([
                    'vendor' => fn ($query) => $query->withTrashed(),
                    'items',
                ])
                ->whereKey($invoiceId)
                ->where('status', DocumentStatus::Posted)
                ->firstOrFail();

            $remaining = $notes->remainingQuantities($invoice);
        }

        $invoices = PurchaseInvoice::query()
            ->with(['vendor' => fn ($query) => $query->withTrashed()])
            ->where('status', DocumentStatus::Posted)
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->get();

        return view('purchases.debit-notes.create', [
            'invoices' => $invoices,
            'invoice' => $invoice,
            'remaining' => $remaining,
        ]);
    }

    public function store(
        StoreDebitNoteRequest $request,
        DebitNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $note = $notes->createDraft($request->noteAttributes());

        return $this->savedResponse(
            $request,
            'Debit note saved as draft.',
            route('purchases.debit-notes.show', $note),
        );
    }

    public function show(DebitNote $debitNote): View
    {
        $this->authorize('view', $debitNote);

        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
            'creator',
            'updater',
        ]);

        return view('purchases.debit-notes.show', [
            'note' => $debitNote,
        ]);
    }

    public function post(
        Request $request,
        DebitNote $debitNote,
        DebitNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $this->authorize('update', $debitNote);

        $notes->post($debitNote);

        return $this->savedResponse(
            $request,
            'Debit note posted.',
            route('purchases.debit-notes.show', $debitNote),
        );
    }

    public function cancel(
        CancelDebitNoteRequest $request,
        DebitNote $debitNote,
        DebitNoteService $notes,
    ): RedirectResponse|JsonResponse {
        $notes->cancel($debitNote, $request->validated('cancel_reason'));

        return $this->savedResponse(
            $request,
            'Debit note cancelled.',
            route('purchases.debit-notes.show', $debitNote),
        );
    }

    public function print(DebitNote $debitNote): View
    {
        $this->authorize('view', $debitNote);

        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
            'company',
        ]);

        return view('purchases.debit-notes.print', [
            'note' => $debitNote,
        ]);
    }

    public function pdf(DebitNote $debitNote): Response
    {
        $this->authorize('view', $debitNote);

        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
            'company',
        ]);

        return Pdf::loadView('pdf.debit-note', [
            'note' => $debitNote,
            'company' => $debitNote->company,
        ])->setPaper('a4')->download($debitNote->note_number.'.pdf');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<DebitNote>
     */
    private function debitNoteListQuery(array $filters): Builder
    {
        $search = $filters['q'] ?? '';

        $query = DebitNote::query()
            ->select('debit_notes.*')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('debit_notes.note_number', 'like', '%'.$search.'%')
                        ->orWhereHas('purchaseInvoice', function (Builder $query) use ($search): void {
                            $query->where('invoice_number', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('vendor', function (Builder $query) use ($search): void {
                            $query->withTrashed()
                                ->where('name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn (Builder $query, $fromDate) => $query->whereDate('debit_notes.note_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn (Builder $query, $toDate) => $query->whereDate('debit_notes.note_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn (Builder $query, $status) => $query->where('debit_notes.status', $status))
            ->when($filters['vendor_id'] ?? null, fn (Builder $query, $vendorId) => $query->where('debit_notes.vendor_id', $vendorId))
            ->when(($filters['min_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('debit_notes.total_paise', '>=', $filters['min_amount_paise']))
            ->when(($filters['max_amount_paise'] ?? null) !== null, fn (Builder $query) => $query->where('debit_notes.total_paise', '<=', $filters['max_amount_paise']));

        $sort = $filters['sort'] ?? 'note_date';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';

        match ($sort) {
            'note_number' => $query->orderBy('debit_notes.note_number', $direction),
            'invoice_number' => $query->orderBy(
                PurchaseInvoice::query()
                    ->select('invoice_number')
                    ->whereColumn('purchase_invoices.id', 'debit_notes.purchase_invoice_id')
                    ->limit(1),
                $direction,
            ),
            'vendor_name' => $query->orderBy(
                Vendor::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('vendors.id', 'debit_notes.vendor_id')
                    ->limit(1),
                $direction,
            ),
            'status' => $query->orderBy('debit_notes.status', $direction),
            'total' => $query->orderBy('debit_notes.total_paise', $direction),
            default => $query->orderBy('debit_notes.note_date', $direction),
        };

        return $query->orderByDesc('debit_notes.id');
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array{subtotal_paise: int, total_paise: int}
     */
    private function debitNoteListTotals(array $filters): array
    {
        $query = $this->debitNoteListQuery($filters)
            ->where('debit_notes.status', '!=', DocumentStatus::Cancelled->value);

        return [
            'subtotal_paise' => (int) (clone $query)->sum('debit_notes.subtotal_paise'),
            'total_paise' => (int) (clone $query)->sum('debit_notes.total_paise'),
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
