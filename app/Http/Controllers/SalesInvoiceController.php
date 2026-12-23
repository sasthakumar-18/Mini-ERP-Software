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
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SalesInvoiceController extends Controller
{
    public function index(IndexSalesInvoiceRequest $request): View
    {
        $filters = $request->validated();
        $search = $filters['q'] ?? '';

        $invoices = SalesInvoice::query()
            ->with(['customer' => fn ($query) => $query->withTrashed()])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('invoice_number', 'like', '%'.$search.'%')
                        ->orWhereHas('customer', function ($query) use ($search): void {
                            $query->withTrashed()
                                ->where(function ($query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('email', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['from_date'] ?? null, fn ($query, $fromDate) => $query->whereDate('invoice_date', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn ($query, $toDate) => $query->whereDate('invoice_date', '<=', $toDate))
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->when($filters['payment_status'] ?? null, fn ($query, $paymentStatus) => $query->where('payment_status', $paymentStatus))
            ->latest('invoice_date')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('sales.invoices.index', [
            'invoices' => $invoices,
            'search' => $search,
            'fromDate' => $filters['from_date'] ?? '',
            'toDate' => $filters['to_date'] ?? '',
            'status' => $filters['status'] ?? '',
            'paymentStatus' => $filters['payment_status'] ?? '',
            'statuses' => collect(DocumentStatus::cases())->mapWithKeys(
                fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
            'paymentStatuses' => collect(PaymentStatus::cases())->mapWithKeys(
                fn (PaymentStatus $status): array => [$status->value => ucfirst($status->value)]
            ),
        ]);
    }

    public function create(): View
    {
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

        return view('sales.invoices.create', [
            'products' => $products,
        ]);
    }

    public function show(SalesInvoice $salesInvoice): View
    {
        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
            'payments',
            'creditNotes' => fn ($query) => $query->latest('note_date')->orderByDesc('id'),
        ]);

        return view('sales.invoices.show', [
            'invoice' => $salesInvoice,
        ]);
    }

    public function edit(SalesInvoice $salesInvoice): View|RedirectResponse
    {
        if ($salesInvoice->status !== DocumentStatus::Draft) {
            return redirect()
                ->route('sales.invoices.show', $salesInvoice)
                ->with('error', 'Only draft invoices can be edited.');
        }

        $salesInvoice->load(['customer', 'items']);

        $productIds = $salesInvoice->items->pluck('product_id')->all();

        $products = Product::query()
            ->where(function ($query) use ($productIds): void {
                $query->where('is_active', true)
                    ->orWhereIn('id', $productIds);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'unit_price_paise', 'tax_percent']);

        $customers = Customer::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'name', 'email']);

        return view('sales.invoices.edit', [
            'invoice' => $salesInvoice,
            'products' => $products,
            'customers' => $customers,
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
        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
            'payments',
        ]);

        return view('sales.invoices.print', [
            'invoice' => $salesInvoice,
        ]);
    }

    public function pdf(SalesInvoice $salesInvoice): Response
    {
        $salesInvoice->load([
            'customer' => fn ($query) => $query->withTrashed(),
            'items',
        ]);

        return Pdf::loadView('pdf.sales-invoice', [
            'invoice' => $salesInvoice,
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
