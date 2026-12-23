<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Http\Requests\CancelCreditNoteRequest;
use App\Http\Requests\CreateCreditNoteRequest;
use App\Http\Requests\IndexCreditNoteRequest;
use App\Http\Requests\StoreCreditNoteRequest;
use App\Models\CreditNote;
use App\Models\SalesInvoice;
use App\Services\CreditNoteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CreditNoteController extends Controller
{
    public function index(IndexCreditNoteRequest $request): View
    {
        $search = $request->validated('q') ?? '';

        $notes = CreditNote::query()
            ->with([
                'customer' => fn ($query) => $query->withTrashed(),
                'salesInvoice',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('note_number', 'like', '%'.$search.'%')
                        ->orWhereHas('salesInvoice', function ($query) use ($search): void {
                            $query->where('invoice_number', 'like', '%'.$search.'%');
                        })
                        ->orWhereHas('customer', function ($query) use ($search): void {
                            $query->withTrashed()
                                ->where(function ($query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->latest('note_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('sales.credit-notes.index', [
            'notes' => $notes,
            'search' => $search,
        ]);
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
        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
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
        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
        ]);

        return view('sales.credit-notes.print', [
            'note' => $creditNote,
        ]);
    }

    public function pdf(CreditNote $creditNote): Response
    {
        $creditNote->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'salesInvoice',
            'items.salesInvoiceItem',
        ]);

        return Pdf::loadView('pdf.credit-note', [
            'note' => $creditNote,
        ])->setPaper('a4')->download($creditNote->note_number.'.pdf');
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
