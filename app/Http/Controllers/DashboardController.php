<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function index(DashboardService $dashboard): View
    {
        $this->authorize('viewDashboard');

        return view('dashboard', [
            'summary' => $dashboard->summary(),
            'lowStockProducts' => $dashboard->lowStockProducts(),
            'recentInvoices' => $dashboard->recentInvoices(),
        ]);
    }

    public function salesChart(DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewDashboard');

        return response()->json($dashboard->salesLastSevenDays());
    }

    public function topProductsChart(DashboardService $dashboard): JsonResponse
    {
        $this->authorize('viewDashboard');

        return response()->json($dashboard->topProducts());
    }
}
