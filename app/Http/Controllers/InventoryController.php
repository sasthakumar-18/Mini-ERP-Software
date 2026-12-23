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
            ->with(['creator', 'updater'])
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
        $filters = $request->listFilters();
        $search = $filters['q'];

        $movements = StockMovement::query()
            ->select('stock_movements.*')
            ->with([
                'product' => fn ($query) => $query->withTrashed(),
                'reference' => fn (MorphTo $morphTo) => $morphTo->withTrashed(),
                'creator',
            ])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('stock_movements.reason', 'like', '%'.$search.'%')
                        ->orWhereHas('product', function ($query) use ($search): void {
                            $query->withTrashed()
                                ->where(function ($query) use ($search): void {
                                    $query->where('name', 'like', '%'.$search.'%')
                                        ->orWhere('code', 'like', '%'.$search.'%');
                                });
                        });
                });
            })
            ->when($filters['product_id'], fn ($query, $productId) => $query->where('stock_movements.product_id', $productId))
            ->when($filters['from_date'], fn ($query, $fromDate) => $query->whereDate('stock_movements.created_at', '>=', $fromDate))
            ->when($filters['to_date'], fn ($query, $toDate) => $query->whereDate('stock_movements.created_at', '<=', $toDate))
            ->when($filters['type'], fn ($query, $type) => $query->where('stock_movements.type', $type));

        match ($filters['sort']) {
            'product_name' => $movements->orderBy(
                Product::query()
                    ->withTrashed()
                    ->select('name')
                    ->whereColumn('products.id', 'stock_movements.product_id')
                    ->limit(1),
                $filters['direction'],
            ),
            'type' => $movements->orderBy('stock_movements.type', $filters['direction']),
            'quantity_change' => $movements->orderBy('stock_movements.quantity_change', $filters['direction']),
            'stock_after' => $movements->orderBy('stock_movements.stock_after', $filters['direction']),
            default => $movements->orderBy('stock_movements.created_at', $filters['direction']),
        };

        $products = Product::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get(['id', 'code', 'name']);

        $data = [
            'movements' => $movements->orderByDesc('stock_movements.id')->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'productOptions' => $products->mapWithKeys(
                fn (Product $product): array => [$product->id => $product->code.' · '.$product->name]
            ),
            'typeOptions' => collect(StockMovementType::cases())->mapWithKeys(
                fn (StockMovementType $type): array => [$type->value => str_replace('_', ' ', $type->value)]
            ),
            'activeFilterCount' => collect([
                $filters['product_id'],
                $filters['type'],
            ])->filter()->count(),
        ];

        return $this->listView($request, 'inventory.ledger', 'inventory.partials.ledger-results', $data);
    }

    public function createAdjustment(): View
    {
        $this->authorize('adjust', Product::class);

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
