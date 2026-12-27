<?php

use App\Http\Controllers\Panel\OrderController;
use App\Http\Controllers\Panel\SessionController;
use App\Http\Controllers\ReceiveOrderController;
use App\Http\Middleware\VerifyStoreSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/orders', ReceiveOrderController::class)->middleware(VerifyStoreSignature::class);

Route::post('/session', [SessionController::class, 'store'])->middleware('throttle:login');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('/session', [SessionController::class, 'show']);
    Route::delete('/session', [SessionController::class, 'destroy']);

    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{order:external_id}', [OrderController::class, 'show']);

    Route::middleware('can:handle-orders')->group(function () {
        Route::post('/orders/{order:external_id}/retry', [OrderController::class, 'retry']);
        Route::post('/orders/{order:external_id}/suggestions/{suggestion}/approve', [OrderController::class, 'approve'])->whereNumber('suggestion');
        Route::post('/orders/{order:external_id}/suggestions/{suggestion}/reject', [OrderController::class, 'reject'])->whereNumber('suggestion');
    });
});
