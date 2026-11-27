<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\ApiClientController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BeneficiaryController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CommissionController;
use App\Http\Controllers\Admin\ConversionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LiveAccessController as AdminLiveAccessController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\ReconciliationController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\WebhookController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PortalAuthController;
use App\Http\Controllers\Developer\DashboardController as DeveloperDashboardController;
use App\Http\Controllers\Developer\LiveAccessController as DeveloperLiveAccessController;
use App\Http\Controllers\Developer\ProfileController as DeveloperProfileController;
use App\Http\Controllers\Developer\SecurityController as DeveloperSecurityController;
use App\Http\Controllers\Public\ComingSoonController;
use App\Http\Controllers\Public\OrderController;
use App\Http\Controllers\Public\OrderWizardController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\PaymentController;
use App\Http\Controllers\Public\PricingController;
use App\Http\Controllers\Public\SandboxController;
use App\Http\Controllers\Public\SeoController;
use App\Http\Controllers\Public\StatusController;
use App\Http\Controllers\Webhooks\ProviderWebhookController;
use Illuminate\Support\Facades\Route;

Route::middleware('maintenance')->group(function (): void {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('/how-it-works', [PageController::class, 'howItWorks'])->name('how-it-works');
    Route::get('/ngn-collections', [PageController::class, 'ngn'])->name('ngn');
    Route::get('/usd-collections', [PageController::class, 'usd'])->name('usd');
    Route::get('/pricing', [PageController::class, 'pricing'])->name('pricing');
    Route::post('/pricing/estimate', [PricingController::class, 'estimate'])->middleware('throttle:pricing-estimate')->name('pricing.estimate');
    Route::get('/faq', [PageController::class, 'faq'])->name('faq');
    Route::get('/contact', [PageController::class, 'contact'])->name('contact');
    Route::post('/contact', [PageController::class, 'submitContact'])->middleware('throttle:contact')->name('contact.submit');
    Route::get('/terms', [PageController::class, 'terms'])->name('terms');
    Route::get('/privacy', [PageController::class, 'privacy'])->name('privacy');
    Route::get('/refund-policy', [PageController::class, 'refunds'])->name('refunds');
    Route::get('/security', [PageController::class, 'security'])->name('security');
    Route::get('/status', StatusController::class)->name('status');
    Route::get('/coming-soon', [ComingSoonController::class, 'show'])->name('coming-soon');
    Route::get('/track', [PageController::class, 'track'])->middleware('throttle:track-order')->name('track');
    Route::get('/developers', [PageController::class, 'developers'])->name('developers');

    Route::prefix('create')->name('create.')->group(function (): void {
        Route::get('/', [OrderWizardController::class, 'start'])->name('start');
        Route::post('/currency', [OrderWizardController::class, 'storeCurrency'])->middleware('throttle:create-order')->name('currency.store');
        Route::get('/amount', [OrderWizardController::class, 'amount'])->name('amount');
        Route::post('/amount', [OrderWizardController::class, 'storeAmount'])->name('amount.store');
        Route::get('/beneficiary', [OrderWizardController::class, 'beneficiary'])->name('beneficiary');
        Route::post('/beneficiary/validate', [OrderWizardController::class, 'validateBeneficiary'])->middleware('throttle:bank-lookup')->name('beneficiary.validate');
        Route::post('/beneficiary/verify', [OrderWizardController::class, 'verifyBeneficiary'])->middleware('throttle:bank-lookup')->name('beneficiary.verify');
        Route::get('/review', [OrderWizardController::class, 'review'])->name('review');
        Route::post('/reset', [OrderWizardController::class, 'reset'])->name('reset');
    });

    Route::post('/orders', [OrderWizardController::class, 'create'])->middleware('throttle:create-order')->name('orders.store');

    Route::get('/order/{token}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/order/{token}/duplicate', [OrderController::class, 'duplicate'])->middleware('throttle:create-order')->name('orders.duplicate');
    Route::post('/order/{token}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:create-order')->name('orders.cancel');
    Route::get('/order/{token}/receipt', [OrderController::class, 'receipt'])->name('orders.receipt');

    Route::get('/pay/{token}', [PaymentController::class, 'show'])->name('pay.show');
    Route::get('/pay/{token}/receipt', [PaymentController::class, 'receipt'])->name('pay.receipt');
    Route::post('/pay/{token}/receipt-email', [PaymentController::class, 'emailReceipt'])->middleware('throttle:payer-receipt')->name('pay.receipt.email');
    Route::get('/pay/{token}/qr.png', [PaymentController::class, 'qr'])->middleware('throttle:status-poll')->name('pay.qr');

    Route::get('/sandbox/pay/{token}', [SandboxController::class, 'show'])->name('sandbox.show');
    Route::post('/sandbox/pay/{token}', [SandboxController::class, 'pay'])->name('sandbox.pay');
});

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [PortalAuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [PortalAuthController::class, 'login'])->middleware('throttle:portal-login')->name('login.store');
    Route::get('/login/mfa', [PortalAuthController::class, 'showMfaChallenge'])->middleware('throttle:portal-login')->name('login.mfa.challenge');
    Route::post('/login/mfa', [PortalAuthController::class, 'verifyMfaChallenge'])->middleware('throttle:portal-login')->name('login.mfa.challenge.verify');
    Route::post('/login/mfa/email', [PortalAuthController::class, 'sendEmailCode'])->middleware('throttle:portal-login')->name('login.mfa.challenge.email');
    Route::get('/register', [PortalAuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [PortalAuthController::class, 'register'])->middleware('throttle:portal-login')->name('register.store');
    Route::get('/forgot-password', [PasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'send'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset')->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('/logout', [PortalAuthController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
});

Route::prefix('developer')->name('developer.')->middleware(['auth', 'developer'])->group(function (): void {
    Route::get('/', [DeveloperDashboardController::class, 'index'])->name('dashboard');
    Route::post('/api-keys', [DeveloperDashboardController::class, 'storeKey'])->name('api-keys.store');
    Route::post('/api-keys/{client}/revoke', [DeveloperDashboardController::class, 'revokeKey'])->name('api-keys.revoke');
    Route::get('/profile', [DeveloperProfileController::class, 'edit'])->name('profile');
    Route::patch('/profile', [DeveloperProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [DeveloperProfileController::class, 'updatePassword'])->name('profile.password');
    Route::get('/security', [DeveloperSecurityController::class, 'index'])->name('security');
    Route::get('/security/mfa', [DeveloperSecurityController::class, 'showMfaSetup'])->name('security.mfa.setup');
    Route::post('/security/mfa', [DeveloperSecurityController::class, 'storeMfaSetup'])->name('security.mfa.store');
    Route::post('/security/mfa/skip', [DeveloperSecurityController::class, 'skipMfaSetup'])->name('security.mfa.skip');
    Route::post('/security/email/enable', [DeveloperSecurityController::class, 'enableEmailMfa'])->name('security.email.enable');
    Route::post('/security/email/disable', [DeveloperSecurityController::class, 'disableEmailMfa'])->name('security.email.disable');
    Route::get('/live-access', [DeveloperLiveAccessController::class, 'show'])->name('live-access.show');
    Route::post('/live-access', [DeveloperLiveAccessController::class, 'store'])->name('live-access.store');
});

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

Route::post('/webhooks/{provider}', ProviderWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.provider');

Route::prefix('admin')->name('admin.')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.store');
    Route::get('/login/mfa', [AuthController::class, 'showMfaChallenge'])->middleware('throttle:admin-login')->name('mfa.challenge');
    Route::post('/login/mfa', [AuthController::class, 'verifyMfaChallenge'])->middleware('throttle:admin-login')->name('mfa.challenge.verify');
    Route::post('/login/mfa/email', [AuthController::class, 'sendEmailCode'])->middleware('throttle:admin-login')->name('mfa.challenge.email');

    Route::middleware('auth:admin')->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/mfa/setup', [AuthController::class, 'showMfaSetup'])->name('mfa.setup');
        Route::post('/mfa/setup', [AuthController::class, 'storeMfaSetup'])->name('mfa.setup.store');
        Route::post('/mfa/skip', [AuthController::class, 'skipMfaSetup'])->name('mfa.skip');
    });

    Route::middleware(['auth:admin', 'admin.mfa'])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/security', [AuthController::class, 'showSecurity'])->name('security');
        Route::post('/security/email/enable', [AuthController::class, 'enableEmailMfa'])->name('security.email.enable');
        Route::post('/security/email/disable', [AuthController::class, 'disableEmailMfa'])->name('security.email.disable');

        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');

        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/verify-provider', [AdminOrderController::class, 'verifyProvider'])->middleware('admin.role:super_admin,finance,support')->name('orders.verify');
        Route::post('/orders/{order}/resolve', [AdminOrderController::class, 'resolve'])->middleware('admin.role:super_admin,finance')->name('orders.resolve');
        Route::post('/orders/{order}/retry-payout', [AdminOrderController::class, 'retryPayout'])->middleware('admin.role:super_admin,finance')->name('orders.retry-payout');

        Route::get('/beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
        Route::get('/beneficiaries/{beneficiary}/reveal', [BeneficiaryController::class, 'reveal'])->middleware('admin.role:super_admin,finance,support')->name('beneficiaries.reveal');

        Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
        Route::get('/collections/{collection}', [CollectionController::class, 'show'])->name('collections.show');

        Route::get('/settlements', [SettlementController::class, 'index'])->name('settlements.index');
        Route::get('/settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');

        Route::get('/payouts', [PayoutController::class, 'index'])->name('payouts.index');
        Route::post('/payouts/{payout}/check', [PayoutController::class, 'check'])->middleware('admin.role:super_admin,finance')->name('payouts.check');
        Route::post('/payouts/{payout}/query', [PayoutController::class, 'query'])->middleware('admin.role:super_admin,finance')->name('payouts.query');

        Route::get('/conversions', [ConversionController::class, 'index'])->name('conversions.index');
        Route::get('/conversions/{conversion}', [ConversionController::class, 'show'])->name('conversions.show');

        Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');
        Route::get('/commissions/create', [CommissionController::class, 'create'])->middleware('admin.role:super_admin')->name('commissions.create');
        Route::post('/commissions', [CommissionController::class, 'store'])->middleware('admin.role:super_admin')->name('commissions.store');
        Route::get('/commissions/{commission}/edit', [CommissionController::class, 'edit'])->middleware('admin.role:super_admin')->name('commissions.edit');
        Route::put('/commissions/{commission}', [CommissionController::class, 'update'])->middleware('admin.role:super_admin')->name('commissions.update');
        Route::post('/commissions/{commission}/toggle', [CommissionController::class, 'toggle'])->middleware('admin.role:super_admin')->name('commissions.toggle');

        Route::get('/providers', [ProviderController::class, 'index'])->name('providers.index');
        Route::put('/providers/{provider}', [ProviderController::class, 'update'])->middleware('admin.role:super_admin')->name('providers.update');
        Route::post('/providers/{provider}/activate', [ProviderController::class, 'activate'])->middleware('admin.role:super_admin')->name('providers.activate');

        Route::get('/live-requests', [AdminLiveAccessController::class, 'index'])->middleware('admin.role:super_admin,finance,support')->name('live-requests.index');
        Route::get('/live-requests/{liveRequest}', [AdminLiveAccessController::class, 'show'])->middleware('admin.role:super_admin,finance,support')->name('live-requests.show');
        Route::post('/live-requests/{liveRequest}/approve', [AdminLiveAccessController::class, 'approve'])->middleware('admin.role:super_admin,finance')->name('live-requests.approve');
        Route::post('/live-requests/{liveRequest}/reject', [AdminLiveAccessController::class, 'reject'])->middleware('admin.role:super_admin,finance')->name('live-requests.reject');
        Route::get('/live-requests/{liveRequest}/documents/{document}', [AdminLiveAccessController::class, 'download'])->middleware('admin.role:super_admin,finance,support')->name('live-requests.documents.download');

        Route::get('/api-clients', [ApiClientController::class, 'index'])->middleware('admin.role:super_admin')->name('api-clients.index');
        Route::post('/api-clients', [ApiClientController::class, 'store'])->middleware('admin.role:super_admin')->name('api-clients.store');
        Route::post('/api-clients/{client}/revoke', [ApiClientController::class, 'revoke'])->middleware('admin.role:super_admin')->name('api-clients.revoke');

        Route::get('/webhooks', [WebhookController::class, 'index'])->name('webhooks.index');
        Route::get('/webhooks/{webhook}', [WebhookController::class, 'show'])->name('webhooks.show');
        Route::post('/webhooks/{webhook}/replay', [WebhookController::class, 'replay'])->middleware('admin.role:super_admin,finance')->name('webhooks.replay');

        Route::get('/reconciliation', [ReconciliationController::class, 'index'])->name('reconciliation.index');

        Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
        Route::get('/ledger', [ReportController::class, 'ledger'])->name('ledger.index');

        Route::get('/activity', [ActivityLogController::class, 'index'])->name('activity.index');

        Route::get('/settings', [SettingsController::class, 'index'])->middleware('admin.role:super_admin')->name('settings.index');
        Route::put('/settings', [SettingsController::class, 'update'])->middleware('admin.role:super_admin')->name('settings.update');
    });
});
