<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CustomerController;
use App\Http\Controllers\Api\OrderController;
use App\Http\Controllers\Api\ProductController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function (): void {
    Route::post('/logout', [AuthController::class, 'logout']);

    Route::middleware('company.api')->group(function (): void {
        Route::post('/orders/preview', [OrderController::class, 'preview']);
        Route::post('/orders', [OrderController::class, 'store']);

        Route::get('/customers/lookup', [CustomerController::class, 'lookup']);
        Route::get('/customers/{email}/orders', [CustomerController::class, 'orders'])
            ->where('email', '[^/]+');
        Route::get('/customers/{email}/outstanding', [CustomerController::class, 'outstanding'])
            ->where('email', '[^/]+');

        Route::get('/products/low-stock', [ProductController::class, 'lowStock']);
    });
});
