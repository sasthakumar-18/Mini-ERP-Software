<?php

namespace App\Http\Controllers;

use App\Http\Requests\IndexProductRequest;
use App\Http\Requests\StoreProductRequest;
use App\Http\Requests\UpdateProductRequest;
use App\Models\Product;
use App\Services\ProductService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProductController extends Controller
{
    public function index(IndexProductRequest $request): View
    {
        $filters = $request->listFilters();
        $search = $filters['q'];
        $threshold = (int) config('inventory.low_stock_threshold');

        $products = Product::query()
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('code', 'like', '%'.$search.'%');
                });
            })
            ->when($filters['status'] === 'active', fn ($query) => $query->where('is_active', true))
            ->when($filters['status'] === 'inactive', fn ($query) => $query->where('is_active', false))
            ->when($filters['low_stock'], fn ($query) => $query->lowStock($threshold));

        match ($filters['sort']) {
            'code' => $products->orderBy('code', $filters['direction']),
            'unit_price' => $products->orderBy('unit_price_paise', $filters['direction']),
            'stock_on_hand' => $products->orderBy('stock_on_hand', $filters['direction']),
            'status' => $products->orderBy('is_active', $filters['direction']),
            default => $products->orderBy('name', $filters['direction']),
        };

        $data = [
            'products' => $products->orderBy('id')->paginate($filters['per_page'])->withQueryString(),
            'filters' => $filters,
            'activeFilterCount' => collect([
                $filters['status'],
                $filters['low_stock'] ? 'low_stock' : null,
            ])->filter()->count(),
        ];

        return $this->listView($request, 'products.index', 'products.partials.results', $data);
    }

    public function create(): View
    {
        $this->authorize('create', Product::class);

        return view('products.create');
    }

    public function store(StoreProductRequest $request, ProductService $products): RedirectResponse|JsonResponse
    {
        $product = $products->create($request->productAttributes(), $request->openingStock());

        return $this->savedResponse(
            $request,
            'Product created.',
            route('products.show', $product),
        );
    }

    public function show(Product $product): View
    {
        $this->authorize('view', $product);

        $product->load(['creator', 'updater']);

        return view('products.show', [
            'product' => $product,
        ]);
    }

    public function edit(Product $product): View
    {
        $this->authorize('update', $product);

        return view('products.edit', [
            'product' => $product,
        ]);
    }

    public function update(UpdateProductRequest $request, Product $product): RedirectResponse|JsonResponse
    {
        $product->update($request->productAttributes());

        return $this->savedResponse(
            $request,
            'Product updated.',
            route('products.show', $product),
        );
    }

    public function destroy(Request $request, Product $product): RedirectResponse|JsonResponse
    {
        $this->authorize('delete', $product);

        $product->delete();

        return $this->savedResponse(
            $request,
            'Product deleted.',
            route('products.index'),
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
