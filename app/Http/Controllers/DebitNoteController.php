<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Http\Requests\CancelDebitNoteRequest;
use App\Http\Requests\CreateDebitNoteRequest;
use App\Http\Requests\IndexDebitNoteRequest;
use App\Http\Requests\StoreDebitNoteRequest;
use App\Models\DebitNote;
use App\Models\PurchaseInvoice;
use App\Services\DebitNoteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class DebitNoteController extends Controller
{
    public function index(IndexDebitNoteRequest $request): View
    {
        $search = $request->validated('q') ?? '';

        $notes = DebitNote::query()
            ->with([
                'vendor' => fn ($query) => $query->withTrashed(),
                'purchaseInvoice',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('note_number', 'like', '%'.$search.'%')
                        ->orWhereHas('purchaseInvoice', function ($query) use ($search): void {
                            $query->where('invoice_number', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('vendor', function ($query) use ($search): void {
                            $query->withTrashed()
                                ->where('name', 'like', '%'.$search.'%');
                        });
                });
            })
            ->latest('note_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('purchases.debit-notes.index', [
            'notes' => $notes,
            'search' => $search,
        ]);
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
        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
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
        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
        ]);

        return view('purchases.debit-notes.print', [
            'note' => $debitNote,
        ]);
    }

    public function pdf(DebitNote $debitNote): Response
    {
        $debitNote->load([
            'vendor' => fn ($query) => $query->withTrashed(),
            'purchaseInvoice',
            'items.purchaseInvoiceItem',
        ]);

        return Pdf::loadView('pdf.debit-note', [
            'note' => $debitNote,
        ])->setPaper('a4')->download($debitNote->note_number.'.pdf');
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
