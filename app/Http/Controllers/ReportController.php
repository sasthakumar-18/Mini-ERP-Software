<?php

namespace App\Http\Controllers;

use App\Enums\DocumentStatus;
use App\Enums\PaymentStatus;
use App\Http\Requests\IndexAgeingReportRequest;
use App\Http\Requests\IndexCustomerOutstandingReportRequest;
use App\Http\Requests\IndexPurchaseReportRequest;
use App\Http\Requests\IndexSalesReportRequest;
use App\Http\Requests\IndexStockValuationReportRequest;
use App\Http\Requests\IndexVendorOutstandingReportRequest;
use App\Services\ReportService;
use Illuminate\Contracts\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(): View
    {
        $this->authorize('viewReports');

        return view('reports.index');
    }

    public function sales(IndexSalesReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->sales($filters);

        return view('reports.sales', [
            'invoices' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'customers' => $reports->customers(),
            'statuses' => $this->statusOptions(),
            'paymentStatuses' => $this->paymentStatusOptions(),
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportSales(IndexSalesReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportSales($request->validated());
    }

    public function purchases(IndexPurchaseReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->purchases($filters);

        return view('reports.purchases', [
            'invoices' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'vendors' => $reports->vendors(),
            'statuses' => $this->statusOptions(),
            'paymentStatuses' => $this->paymentStatusOptions(),
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportPurchases(IndexPurchaseReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportPurchases($request->validated());
    }

    public function stockValuation(IndexStockValuationReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->stockValuation($filters);

        return view('reports.stock-valuation', [
            'products' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportStockValuation(IndexStockValuationReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportStockValuation($request->validated());
    }

    public function customerOutstanding(IndexCustomerOutstandingReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->customerOutstanding($filters);

        return view('reports.customer-outstanding', [
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'customers' => $reports->customers(),
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportCustomerOutstanding(IndexCustomerOutstandingReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportCustomerOutstanding($request->validated());
    }

    public function vendorOutstanding(IndexVendorOutstandingReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->vendorOutstanding($filters);

        return view('reports.vendor-outstanding', [
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'vendors' => $reports->vendors(),
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportVendorOutstanding(IndexVendorOutstandingReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportVendorOutstanding($request->validated());
    }

    public function ageing(IndexAgeingReportRequest $request, ReportService $reports): View
    {
        $filters = $request->validated();
        $report = $reports->ageing($filters);

        return view('reports.ageing', [
            'rows' => $report['rows'],
            'totals' => $report['totals'],
            'filters' => $filters,
            'customers' => $reports->customers(),
            'vendors' => $reports->vendors(),
            'exportQuery' => $request->query(),
        ]);
    }

    public function exportAgeing(IndexAgeingReportRequest $request, ReportService $reports): StreamedResponse
    {
        return $reports->exportAgeing($request->validated());
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        return collect(DocumentStatus::cases())->mapWithKeys(
            fn (DocumentStatus $status): array => [$status->value => ucfirst($status->value)]
        )->all();
    }

    /**
     * @return array<string, string>
     */
    private function paymentStatusOptions(): array
    {
        return collect(PaymentStatus::cases())->mapWithKeys(
            fn (PaymentStatus $status): array => [$status->value => ucfirst($status->value)]
        )->all();
    }
}
