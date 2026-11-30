<?php

use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\MetaController;
use App\Http\Controllers\Api\V1\PaymentOrderController as DeveloperPaymentOrderController;
use App\Http\Controllers\Public\PaymentController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::get('/payments/{token}/status', [PaymentController::class, 'status'])
        ->middleware('throttle:status-poll')
        ->name('api.payments.status');

    Route::middleware('api.client')->group(function (): void {
        Route::get('/currencies', [MetaController::class, 'currencies'])->middleware(['api.signature', 'api.scope:read'])->name('api.currencies');
        Route::get('/banks', [MetaController::class, 'banks'])->middleware(['api.signature', 'api.scope:read'])->name('api.banks');
        Route::get('/sandbox/rates', [MetaController::class, 'sandboxRates'])->middleware(['api.signature', 'api.scope:read'])->name('api.sandbox.rates');

        Route::get('/payment-orders', [DeveloperPaymentOrderController::class, 'index'])->middleware(['api.signature', 'api.scope:read'])->name('api.orders.index');
        Route::post('/payment-orders', [DeveloperPaymentOrderController::class, 'store'])->middleware(['api.signature', 'api.scope:orders.write'])->name('api.orders.store');
        Route::get('/payment-orders/{reference}', [DeveloperPaymentOrderController::class, 'show'])->middleware(['api.signature', 'api.scope:read'])->name('api.orders.show');
        Route::post('/payment-orders/{reference}/refunds', [DeveloperPaymentOrderController::class, 'refund'])->middleware(['api.signature', 'api.scope:refunds.write'])->name('api.orders.refund');
        Route::post('/sandbox/payment-orders/{reference}/pay', [DeveloperPaymentOrderController::class, 'sandboxPay'])->middleware(['api.signature', 'api.scope:sandbox.write'])->name('api.orders.sandbox-pay');
    });

    Route::get('/health', HealthController::class)->name('api.health');
});
