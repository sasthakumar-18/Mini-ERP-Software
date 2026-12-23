<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Http\Requests\IndexInventoryRequest;
use App\Http\Requests\IndexStockLedgerRequest;
use App\Http\Requests\StoreStockAdjustmentRequest;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\StockAdjustmentService;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InventoryController extends Controller
{
    public function index(IndexInventoryRequest $request): View
    {
        $filters = $request->validated();
        $search = $filters['q'] ?? '';
        $lowStockOnly = (bool) ($filters['low_stock'] ?? false);
        $threshold = (int) config('inventory.low_stock_threshold');

        $products = Product::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                });
            })
            ->when($lowStockOnly, fn ($query) => $query->lowStock($threshold))
            ->orderBy('name')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('inventory.index', [
            'products' => $products,
            'search' => $search,
            'lowStockOnly' => $lowStockOnly,
        ]);
    }

    public function ledger(IndexStockLedgerRequest $request): View
    {
        $filters = $request->validated();

        $movements = StockMovement::query()
            ->with([
                'product' => fn ($query) => $query->withTrashed(),
                'reference' => fn (MorphTo $morphTo) => $morphTo->withTrashed(),
            ])
            ->when($filters['product_id'] ?? null, fn ($query, $productId) => $query->where('product_id', $productId))
            ->when($filters['from_date'] ?? null, fn ($query, $fromDate) => $query->whereDate('created_at', '>=', $fromDate))
            ->when($filters['to_date'] ?? null, fn ($query, $toDate) => $query->whereDate('created_at', '<=', $toDate))
            ->when($filters['type'] ?? null, fn ($query, $type) => $query->where('type', $type))
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $products = Product::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        return view('inventory.ledger', [
            'movements' => $movements,
            'products' => $products,
            'productOptions' => $products->mapWithKeys(
                fn (Product $product): array => [$product->id => $product->code.' · '.$product->name]
            ),
            'typeOptions' => collect(StockMovementType::cases())->mapWithKeys(
                fn (StockMovementType $type): array => [$type->value => str_replace('_', ' ', $type->value)]
            ),
            'productId' => $filters['product_id'] ?? '',
            'fromDate' => $filters['from_date'] ?? '',
            'toDate' => $filters['to_date'] ?? '',
            'type' => $filters['type'] ?? '',
        ]);
    }

    public function createAdjustment(): View
    {
        $products = Product::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name', 'stock_on_hand']);

        return view('inventory.adjust', [
            'productOptions' => $products->mapWithKeys(
                fn (Product $product): array => [
                    $product->id => $product->code.' · '.$product->name.' ('.$product->stock_on_hand.')',
                ]
            ),
        ]);
    }

    public function storeAdjustment(
        StoreStockAdjustmentRequest $request,
        StockAdjustmentService $adjustments,
    ): RedirectResponse|JsonResponse {
        $validated = $request->validated();

        $adjustments->adjust(
            (int) $validated['product_id'],
            (int) $validated['quantity_change'],
            $validated['reason'],
        );

        return $this->savedResponse(
            $request,
            'Stock adjusted.',
            route('inventory.ledger', ['product_id' => $validated['product_id']]),
        );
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
