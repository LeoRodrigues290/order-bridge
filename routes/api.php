<?php

use App\Http\Controllers\ReceiveOrderController;
use App\Http\Middleware\VerifyStoreSignature;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/orders', ReceiveOrderController::class)->middleware(VerifyStoreSignature::class);
