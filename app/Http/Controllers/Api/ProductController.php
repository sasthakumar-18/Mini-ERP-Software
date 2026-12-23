<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\LowStockProductRequest;
use App\Http\Resources\ProductResource;
use App\Models\Product;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProductController extends Controller
{
    public function lowStock(LowStockProductRequest $request): AnonymousResourceCollection
    {
        $products = Product::query()
            ->lowStock($request->threshold())
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return ProductResource::collection($products);
    }
}
