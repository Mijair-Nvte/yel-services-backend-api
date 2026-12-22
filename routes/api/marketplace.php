<?php

use App\Http\Controllers\Api\Marketplace\CatalogController;
use App\Http\Controllers\Api\Marketplace\CheckoutController;
use App\Http\Controllers\Api\Marketplace\OrderController;
use App\Http\Controllers\Api\Marketplace\ProfileController;
use Illuminate\Support\Facades\Route;

/*
| Rutas de la tienda (yel-market).
| Se cargan desde routes/api.php con el prefijo /api/v1/marketplace/{companyUid}.
*/

Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/services', [CatalogController::class, 'services']);
Route::get('/services/best-sellers', [CatalogController::class, 'bestSellers']);

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/checkout/{sessionId}', [CheckoutController::class, 'show']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{orderUid}', [OrderController::class, 'show']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);
});
