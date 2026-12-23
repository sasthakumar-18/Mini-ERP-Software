<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\PreviewOrderRequest;
use App\Http\Requests\Api\StoreOrderRequest;
use App\Http\Resources\SalesInvoiceResource;
use App\Services\InvoiceQuoteService;
use App\Services\OrderService;
use Illuminate\Http\JsonResponse;

class OrderController extends Controller
{
    public function preview(PreviewOrderRequest $request, InvoiceQuoteService $quotes): JsonResponse
    {
        $validated = $request->validated();
        $amountReceived = array_key_exists('amount_received', $validated) && $validated['amount_received'] !== null
            ? (int) $validated['amount_received']
            : null;

        return response()->json([
            'data' => $quotes->quote($validated['items'], $amountReceived),
        ]);
    }

    public function store(StoreOrderRequest $request, OrderService $orders): JsonResponse
    {
        $result = $orders->place(
            $request->validatedPayload(),
            $request->idempotencyKey(),
        );

        return (new SalesInvoiceResource($result['invoice']))
            ->response()
            ->setStatusCode($result['created'] ? 201 : 200);
    }
}
