<?php

use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\PaymentOrderController as DeveloperPaymentOrderController;
use App\Http\Controllers\Public\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/payments/{token}/status', [PaymentController::class, 'status'])
        ->middleware('throttle:status-poll')
        ->name('api.payments.status');

    Route::middleware('api.client')->group(function (): void {
        Route::get('/currencies', [MetaController::class, 'currencies'])->name('api.currencies');
        Route::get('/banks', [MetaController::class, 'banks'])->name('api.banks');
        Route::get('/sandbox/rates', [MetaController::class, 'sandboxRates'])->name('api.sandbox.rates');

        Route::get('/payment-orders', [DeveloperPaymentOrderController::class, 'index'])->name('api.orders.index');
        Route::post('/payment-orders', [DeveloperPaymentOrderController::class, 'store'])->name('api.orders.store');
        Route::get('/payment-orders/{reference}', [DeveloperPaymentOrderController::class, 'show'])->name('api.orders.show');
        Route::post('/sandbox/payment-orders/{reference}/pay', [DeveloperPaymentOrderController::class, 'sandboxPay'])->name('api.orders.sandbox-pay');
    });

    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'service' => 'nara',
        'time' => now()->toIso8601String(),
    ]))->name('api.health');
});
