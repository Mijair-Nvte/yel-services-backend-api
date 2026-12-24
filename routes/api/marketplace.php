<?php

use App\Http\Controllers\Api\Marketplace\Allies\AllyController;
use App\Http\Controllers\Api\Marketplace\CatalogController;
use App\Http\Controllers\Api\Marketplace\CheckoutController;
use App\Http\Controllers\Api\Marketplace\Insurance\InsuranceController;
use App\Http\Controllers\Api\Marketplace\OrderController;
use App\Http\Controllers\Api\Marketplace\ProfileController;
use App\Http\Controllers\Api\Marketplace\Referrals\ReferralController;
use Illuminate\Support\Facades\Route;

/*
| Rutas de la tienda (yel-market).
| Se cargan desde routes/api.php con el prefijo /api/v1/marketplace/{companyUid}.
*/

Route::get('/categories', [CatalogController::class, 'categories']);
Route::get('/services', [CatalogController::class, 'services']);
Route::get('/services/best-sellers', [CatalogController::class, 'bestSellers']);

// Servicios de aliados. El límite es amplio porque todas las solicitudes llegan desde el servidor de la tienda.
Route::get('/allies', [AllyController::class, 'index']);
Route::post('/allies/{allyUid}/requests', [AllyController::class, 'store'])->middleware('throttle:30,1,marketplace-allies');

Route::middleware('auth:sanctum')->group(function () {
    Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:20,1');
    Route::get('/checkout/{sessionId}', [CheckoutController::class, 'show']);
    Route::get('/orders', [OrderController::class, 'index']);
    Route::get('/orders/{orderUid}', [OrderController::class, 'show']);
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile', [ProfileController::class, 'update']);

    // Seguros propios y de personas referidas
    Route::prefix('insurance')->controller(InsuranceController::class)->group(function () {
        Route::get('/options', 'options');
        Route::get('/summary', 'summary');
        Route::get('/', 'index');
        Route::post('/', 'store')->middleware('throttle:10,1,marketplace-insurance');
        Route::get('/{applicationUid}', 'show');
    });

    // Gana refiriendo
    Route::prefix('referrals')->controller(ReferralController::class)->group(function () {
        Route::get('/', 'show');
        Route::post('/join', 'join')->middleware('throttle:10,1,marketplace-referrals');
        Route::get('/summary', 'summary');
        Route::get('/sales', 'sales');
    });
});
