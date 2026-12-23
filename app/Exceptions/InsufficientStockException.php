<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Contracts\Debug\ShouldntReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class InsufficientStockException extends Exception implements ShouldntReport
{
    public function __construct(
        public readonly string $productName,
        public readonly int $availableQuantity,
        public readonly ?int $productId = null,
        public readonly ?int $requestedQuantity = null,
    ) {
        parent::__construct("Insufficient stock for {$productName}. Available quantity: {$availableQuantity}.");
    }

    public function render(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'message' => $this->getMessage(),
                'errors' => [
                    'items' => [$this->getMessage()],
                ],
                'product_id' => $this->productId,
                'product_name' => $this->productName,
                'available_quantity' => $this->availableQuantity,
                'requested_quantity' => $this->requestedQuantity,
            ], 422);
        }

        return back()->with('error', $this->getMessage());
    }
}
