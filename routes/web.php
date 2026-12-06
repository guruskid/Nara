<?php

use App\Http\Controllers\Admin\ActivityLogController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\ApiClientController;
use App\Http\Controllers\Admin\AssuranceController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BeneficiaryController;
use App\Http\Controllers\Admin\CollectionController;
use App\Http\Controllers\Admin\CommissionController;
use App\Http\Controllers\Admin\ConversionController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\DeletionRequestController;
use App\Http\Controllers\Admin\DeveloperController;
use App\Http\Controllers\Admin\DeveloperWebhookController as AdminDeveloperWebhookController;
use App\Http\Controllers\Admin\DeviceIntelligenceController;
use App\Http\Controllers\Admin\DisposableEmailDomainController;
use App\Http\Controllers\Admin\DisputeController;
use App\Http\Controllers\Admin\EmailIntelligenceController;
use App\Http\Controllers\Admin\EmergencyController;
use App\Http\Controllers\Admin\FilingController;
use App\Http\Controllers\Admin\FraudWatchlistController;
use App\Http\Controllers\Admin\IdentityGraphController;
use App\Http\Controllers\Admin\KycReviewController;
use App\Http\Controllers\Admin\LegalRequestController;
use App\Http\Controllers\Admin\LiveAccessController as AdminLiveAccessController;
use App\Http\Controllers\Admin\NetworkController;
use App\Http\Controllers\Admin\OrderController as AdminOrderController;
use App\Http\Controllers\Admin\PasswordResetController as AdminPasswordResetController;
use App\Http\Controllers\Admin\PaymentReportController;
use App\Http\Controllers\Admin\PayoutController;
use App\Http\Controllers\Admin\PayoutIntelligenceController;
use App\Http\Controllers\Admin\ProviderController;
use App\Http\Controllers\Admin\QueueController;
use App\Http\Controllers\Admin\ReconciliationController;
use App\Http\Controllers\Admin\RecoveryController;
use App\Http\Controllers\Admin\RefundController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\RiskController;
use App\Http\Controllers\Admin\SettingChangeController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SettlementController;
use App\Http\Controllers\Admin\TransactionController;
use App\Http\Controllers\Admin\WebhookController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\PortalAuthController;
use App\Http\Controllers\Developer\DashboardController as DeveloperDashboardController;
use App\Http\Controllers\Developer\LiveAccessController as DeveloperLiveAccessController;
use App\Http\Controllers\Developer\OrganisationController as DeveloperOrganisationController;
use App\Http\Controllers\Developer\OrganisationInvitationController as DeveloperOrganisationInvitationController;
use App\Http\Controllers\Developer\ProfileController as DeveloperProfileController;
use App\Http\Controllers\Developer\SecurityController as DeveloperSecurityController;
use App\Http\Controllers\Developer\StatementController as DeveloperStatementController;
use App\Http\Controllers\Developer\WebhookController as DeveloperWebhookController;
use App\Http\Controllers\Public\BeneficiaryVerificationController;
use App\Http\Controllers\Public\ComingSoonController;
use App\Http\Controllers\Public\EvidenceAccessController;
use App\Http\Controllers\Public\OrderController;
use App\Http\Controllers\Public\OrderWizardController;
use App\Http\Controllers\Public\PageController;
use App\Http\Controllers\Public\PaymentController;
use App\Http\Controllers\Public\PricingController;
use App\Http\Controllers\Public\SandboxController;
use App\Http\Controllers\Public\SeoController;
use App\Http\Controllers\Public\StatusController;
use App\Http\Controllers\Webhooks\ChargebackWebhookController;
use App\Http\Controllers\Webhooks\KycWebhookController;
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
    Route::get('/trust', [PageController::class, 'trust'])->name('trust');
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
        Route::get('/verify-email', [OrderWizardController::class, 'showEmailVerification'])->name('verify-email');
        Route::post('/verify-email/send', [OrderWizardController::class, 'sendCreatorEmailOtp'])->middleware('throttle:creator-email-otp')->name('verify-email.send');
        Route::post('/verify-email/verify', [OrderWizardController::class, 'verifyCreatorEmailOtp'])->middleware('throttle:creator-email-otp')->name('verify-email.verify');
        Route::get('/review', [OrderWizardController::class, 'review'])->name('review');
        Route::post('/reset', [OrderWizardController::class, 'reset'])->name('reset');
    });

    Route::post('/orders', [OrderWizardController::class, 'create'])->middleware('throttle:create-order')->name('orders.store');

    Route::get('/order/{token}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('/order/{token}/duplicate', [OrderController::class, 'duplicate'])->middleware('throttle:create-order')->name('orders.duplicate');
    Route::post('/order/{token}/cancel', [OrderController::class, 'cancel'])->middleware('throttle:create-order')->name('orders.cancel');
    Route::post('/order/{token}/keep-alive', [OrderController::class, 'keepAlive'])->middleware('throttle:create-order')->name('orders.keep-alive');
    Route::get('/order/{token}/receipt', [OrderController::class, 'receipt'])->name('orders.receipt');

    Route::get('/p/{code}', [PaymentController::class, 'short'])->middleware('throttle:status-poll')->name('pay.short');
    Route::get('/p/{code}/qr.png', [PaymentController::class, 'qrShort'])->middleware('throttle:status-poll')->name('pay.short.qr');

    Route::get('/pay/{token}', [PaymentController::class, 'show'])->name('pay.show');
    Route::post('/pay/{token}/acknowledge', [PaymentController::class, 'acknowledgeProtection'])->middleware('throttle:status-poll')->name('pay.acknowledge');
    Route::get('/pay/{token}/receipt', [PaymentController::class, 'receipt'])->name('pay.receipt');
    Route::post('/pay/{token}/receipt-email', [PaymentController::class, 'emailReceipt'])->middleware('throttle:payer-receipt')->name('pay.receipt.email');
    Route::post('/pay/{token}/report', [PaymentController::class, 'report'])->middleware('throttle:payer-report')->name('pay.report');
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

Route::middleware(['auth', 'user.session'])->group(function (): void {
    Route::post('/logout', [PortalAuthController::class, 'logout'])->name('logout');
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])->middleware('throttle:6,1')->name('verification.send');
});

Route::prefix('developer')->name('developer.')->middleware(['auth', 'developer', 'user.session'])->group(function (): void {
    Route::get('/', [DeveloperDashboardController::class, 'index'])->name('dashboard');
    Route::post('/api-keys', [DeveloperDashboardController::class, 'storeKey'])->name('api-keys.store');
    Route::post('/api-keys/{client}/revoke', [DeveloperDashboardController::class, 'revokeKey'])->name('api-keys.revoke');
    Route::get('/organisation', [DeveloperOrganisationController::class, 'show'])->name('organisation.show');
    Route::patch('/organisation', [DeveloperOrganisationController::class, 'update'])->name('organisation.update');
    Route::post('/organisation/switch', [DeveloperOrganisationController::class, 'switchOrganisation'])->name('organisation.switch');
    Route::get('/organisation/invitations/{token}', [DeveloperOrganisationInvitationController::class, 'accept'])->name('organisation.invitations.accept');
    Route::post('/organisation/members', [DeveloperOrganisationController::class, 'storeMember'])->name('organisation.members.store');
    Route::patch('/organisation/members/{member}', [DeveloperOrganisationController::class, 'updateMember'])->name('organisation.members.update');
    Route::delete('/organisation/members/{member}', [DeveloperOrganisationController::class, 'destroyMember'])->name('organisation.members.destroy');
    Route::get('/statements', [DeveloperStatementController::class, 'index'])->name('statements.index');
    Route::get('/statements/export', [DeveloperStatementController::class, 'export'])->name('statements.export');
    Route::get('/profile', [DeveloperProfileController::class, 'edit'])->name('profile');
    Route::patch('/profile', [DeveloperProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [DeveloperProfileController::class, 'updatePassword'])->name('profile.password');
    Route::get('/profile/export', [DeveloperProfileController::class, 'export'])->name('profile.export');
    Route::post('/profile/deletion', [DeveloperProfileController::class, 'requestDeletion'])->name('profile.deletion');
    Route::delete('/profile/deletion', [DeveloperProfileController::class, 'cancelDeletion'])->name('profile.deletion.cancel');

    Route::get('/security', [DeveloperSecurityController::class, 'index'])->name('security');
    Route::post('/security/sessions/revoke', [DeveloperSecurityController::class, 'revokeOtherSessions'])->name('security.sessions.revoke');
    Route::get('/security/mfa', [DeveloperSecurityController::class, 'showMfaSetup'])->name('security.mfa.setup');
    Route::post('/security/mfa', [DeveloperSecurityController::class, 'storeMfaSetup'])->name('security.mfa.store');
    Route::post('/security/mfa/skip', [DeveloperSecurityController::class, 'skipMfaSetup'])->name('security.mfa.skip');
    Route::post('/security/email/enable', [DeveloperSecurityController::class, 'enableEmailMfa'])->name('security.email.enable');
    Route::post('/security/email/disable', [DeveloperSecurityController::class, 'disableEmailMfa'])->name('security.email.disable');
    Route::get('/live-access', [DeveloperLiveAccessController::class, 'show'])->name('live-access.show');
    Route::get('/webhooks', [DeveloperWebhookController::class, 'index'])->name('webhooks.index');
    Route::post('/webhooks', [DeveloperWebhookController::class, 'store'])->name('webhooks.store');
    Route::post('/webhooks/deliveries/{delivery}/replay', [DeveloperWebhookController::class, 'replay'])->name('webhooks.replay');
    Route::put('/webhooks/{endpoint}', [DeveloperWebhookController::class, 'update'])->name('webhooks.update');
    Route::delete('/webhooks/{endpoint}', [DeveloperWebhookController::class, 'destroy'])->name('webhooks.destroy');
    Route::post('/webhooks/{endpoint}/rotate', [DeveloperWebhookController::class, 'rotate'])->name('webhooks.rotate');
    Route::post('/webhooks/{endpoint}/test', [DeveloperWebhookController::class, 'test'])->name('webhooks.test');

    Route::post('/live-access', [DeveloperLiveAccessController::class, 'store'])->name('live-access.store');
});

Route::get('/verify-beneficiary/{token}', [BeneficiaryVerificationController::class, 'show'])
    ->middleware('throttle:kyc-otp')
    ->name('beneficiary.verify.show');
Route::post('/verify-beneficiary/{token}/otp', [BeneficiaryVerificationController::class, 'sendOtp'])
    ->middleware('throttle:kyc-otp')
    ->name('beneficiary.verify.otp');
Route::post('/verify-beneficiary/{token}/unlock', [BeneficiaryVerificationController::class, 'unlock'])
    ->middleware('throttle:kyc-otp')
    ->name('beneficiary.verify.unlock');
Route::post('/verify-beneficiary/{token}/submit', [BeneficiaryVerificationController::class, 'submit'])
    ->middleware('throttle:kyc-submit')
    ->name('beneficiary.verify.submit');
Route::get('/law-enforcement/evidence/{token}', [EvidenceAccessController::class, 'download'])
    ->middleware('throttle:30,1')
    ->name('law-enforcement.evidence');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('sitemap');

Route::post('/webhooks/chargebacks/{provider}', ChargebackWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.chargebacks');

Route::post('/webhooks/kyc', KycWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.kyc');

Route::post('/webhooks/{provider}', ProviderWebhookController::class)
    ->middleware('throttle:webhooks')
    ->name('webhooks.provider');

Route::prefix('admin')->name('admin.')->middleware('admin.ip')->group(function (): void {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:admin-login')->name('login.store');
    Route::get('/login/mfa', [AuthController::class, 'showMfaChallenge'])->middleware('throttle:admin-login')->name('mfa.challenge');
    Route::get('/forgot-password', [AdminPasswordResetController::class, 'showRequest'])->name('password.request');
    Route::post('/forgot-password', [AdminPasswordResetController::class, 'send'])->middleware('throttle:password-reset')->name('password.email');
    Route::get('/reset-password/{token}', [AdminPasswordResetController::class, 'showReset'])->name('password.reset');
    Route::post('/reset-password', [AdminPasswordResetController::class, 'reset'])->middleware('throttle:password-reset')->name('password.store');

    Route::post('/login/mfa', [AuthController::class, 'verifyMfaChallenge'])->middleware('throttle:admin-login')->name('mfa.challenge.verify');
    Route::post('/login/mfa/email', [AuthController::class, 'sendEmailCode'])->middleware('throttle:admin-login')->name('mfa.challenge.email');

    Route::middleware(['auth:admin', 'admin.session'])->group(function (): void {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/mfa/setup', [AuthController::class, 'showMfaSetup'])->name('mfa.setup');
        Route::post('/mfa/setup', [AuthController::class, 'storeMfaSetup'])->name('mfa.setup.store');
        Route::post('/mfa/skip', [AuthController::class, 'skipMfaSetup'])->name('mfa.skip');
    });

    Route::middleware(['auth:admin', 'admin.session', 'admin.mfa', 'admin.readonly'])->group(function (): void {
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/security', [AuthController::class, 'showSecurity'])->name('security');
        Route::post('/security/sessions/revoke', [AuthController::class, 'revokeOtherSessions'])->name('security.sessions.revoke');
        Route::post('/security/email/enable', [AuthController::class, 'enableEmailMfa'])->name('security.email.enable');
        Route::post('/security/email/disable', [AuthController::class, 'disableEmailMfa'])->name('security.email.disable');

        Route::get('/transactions', [TransactionController::class, 'index'])->name('transactions.index');
        Route::get('/refunds', [RefundController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('refunds.index');
        Route::get('/recoveries', [RecoveryController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('recoveries.index');
        Route::get('/recoveries/export', [RecoveryController::class, 'export'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('recoveries.export');
        Route::put('/recoveries/{recovery}', [RecoveryController::class, 'update'])->middleware('admin.role:super_admin,admin,finance')->name('recoveries.update');
        Route::get('/payment-reports', [PaymentReportController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support,read_only')->name('payment-reports.index');
        Route::get('/disputes', [DisputeController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support,read_only')->name('disputes.index');
        Route::post('/disputes', [DisputeController::class, 'store'])->middleware('admin.role:super_admin,admin,finance')->name('disputes.store');
        Route::get('/disputes/{dispute}', [DisputeController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support,read_only')->name('disputes.show');
        Route::post('/disputes/{dispute}/status', [DisputeController::class, 'updateStatus'])->middleware('admin.role:super_admin,admin,finance')->name('disputes.status');
        Route::post('/disputes/{dispute}/evidence', [DisputeController::class, 'storeEvidence'])->middleware('admin.role:super_admin,admin,finance,compliance,support')->name('disputes.evidence.store');
        Route::get('/disputes/{dispute}/evidence/{evidence}', [DisputeController::class, 'downloadEvidence'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support,read_only')->name('disputes.evidence.download');

        Route::post('/payment-reports/{report}/reply', [PaymentReportController::class, 'reply'])->middleware('admin.role:super_admin,admin,finance,compliance,support')->name('payment-reports.reply');
        Route::post('/payment-reports/{report}/resolve', [PaymentReportController::class, 'resolve'])->middleware('admin.role:super_admin,admin,finance,compliance,support')->name('payment-reports.resolve');

        Route::get('/queue', [QueueController::class, 'index'])->middleware('admin.role:super_admin')->name('queue.index');
        Route::post('/queue/retry-all', [QueueController::class, 'retryAll'])->middleware('admin.role:super_admin')->name('queue.retry-all');
        Route::post('/queue/{id}/retry', [QueueController::class, 'retry'])->middleware('admin.role:super_admin')->name('queue.retry');
        Route::delete('/queue/{id}', [QueueController::class, 'forget'])->middleware('admin.role:super_admin')->name('queue.forget');

        Route::get('/orders', [AdminOrderController::class, 'index'])->name('orders.index');
        Route::get('/orders/{order}', [AdminOrderController::class, 'show'])->name('orders.show');
        Route::post('/orders/{order}/verify-provider', [AdminOrderController::class, 'verifyProvider'])->middleware('admin.role:super_admin,admin,finance,compliance,support')->name('orders.verify');
        Route::post('/orders/{order}/resolve', [AdminOrderController::class, 'resolve'])->middleware('admin.role:super_admin,admin,finance')->name('orders.resolve');
        Route::post('/orders/{order}/retry-payout', [AdminOrderController::class, 'retryPayout'])->middleware('admin.role:super_admin,admin,finance')->name('orders.retry-payout');

        Route::get('/beneficiaries', [BeneficiaryController::class, 'index'])->name('beneficiaries.index');
        Route::get('/beneficiaries/{beneficiary}', [BeneficiaryController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support,read_only')->name('beneficiaries.show');
        Route::get('/beneficiaries/{beneficiary}/kyc/{record}/document', [BeneficiaryController::class, 'downloadKycDocument'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.kyc-document');
        Route::post('/beneficiaries/{beneficiary}/approve', [BeneficiaryController::class, 'approve'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.approve');
        Route::post('/beneficiaries/{beneficiary}/reject', [BeneficiaryController::class, 'reject'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.reject');
        Route::post('/beneficiaries/{beneficiary}/request-verification', [BeneficiaryController::class, 'requestVerification'])->middleware('admin.role:super_admin,admin,finance,compliance,support')->name('beneficiaries.request-verification');
        Route::post('/beneficiaries/{beneficiary}/request-resubmission', [BeneficiaryController::class, 'requestResubmission'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.request-resubmission');
        Route::post('/beneficiaries/{beneficiary}/identity-checks', [BeneficiaryController::class, 'runIdentityChecks'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.identity-checks');
        Route::post('/beneficiaries/{beneficiary}/suspend', [BeneficiaryController::class, 'suspend'])->middleware('admin.role:super_admin')->name('beneficiaries.suspend');
        Route::post('/beneficiaries/{beneficiary}/reactivate', [BeneficiaryController::class, 'reactivate'])->middleware('admin.role:super_admin')->name('beneficiaries.reactivate');
        Route::post('/settlement-holds/{hold}/release', [BeneficiaryController::class, 'releaseHold'])->middleware('admin.role:super_admin,admin,finance')->name('settlement-holds.release');

        Route::get('/beneficiaries/{beneficiary}/reveal', [BeneficiaryController::class, 'reveal'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('beneficiaries.reveal');

        Route::get('/collections', [CollectionController::class, 'index'])->name('collections.index');
        Route::get('/collections/{collection}', [CollectionController::class, 'show'])->name('collections.show');

        Route::get('/settlements', [SettlementController::class, 'index'])->name('settlements.index');
        Route::get('/settlements/{settlement}', [SettlementController::class, 'show'])->name('settlements.show');

        Route::get('/payouts', [PayoutController::class, 'index'])->name('payouts.index');
        Route::post('/payouts/{payout}/check', [PayoutController::class, 'check'])->middleware('admin.role:super_admin,admin,finance')->name('payouts.check');
        Route::post('/payouts/{payout}/query', [PayoutController::class, 'query'])->middleware('admin.role:super_admin,admin,finance')->name('payouts.query');

        Route::get('/conversions', [ConversionController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('conversions.index');
        Route::get('/conversions/{conversion}', [ConversionController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('conversions.show');

        Route::get('/commissions', [CommissionController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('commissions.index');
        Route::get('/commissions/create', [CommissionController::class, 'create'])->middleware('admin.role:super_admin')->name('commissions.create');
        Route::post('/commissions', [CommissionController::class, 'store'])->middleware('admin.role:super_admin')->name('commissions.store');
        Route::get('/commissions/{commission}/edit', [CommissionController::class, 'edit'])->middleware('admin.role:super_admin')->name('commissions.edit');
        Route::put('/commissions/{commission}', [CommissionController::class, 'update'])->middleware('admin.role:super_admin')->name('commissions.update');
        Route::post('/commissions/{commission}/toggle', [CommissionController::class, 'toggle'])->middleware('admin.role:super_admin')->name('commissions.toggle');

        Route::get('/providers', [ProviderController::class, 'index'])->middleware('admin.role:super_admin')->name('providers.index');
        Route::put('/providers/{provider}', [ProviderController::class, 'update'])->middleware('admin.role:super_admin')->name('providers.update');
        Route::post('/providers/{provider}/activate', [ProviderController::class, 'activate'])->middleware('admin.role:super_admin')->name('providers.activate');
        Route::post('/providers/{provider}/reset-health', [ProviderController::class, 'resetHealth'])->middleware('admin.role:super_admin,admin,finance')->name('providers.reset-health');

        Route::get('/live-requests', [AdminLiveAccessController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support')->name('live-requests.index');
        Route::get('/deletion-requests', [DeletionRequestController::class, 'index'])->middleware('admin.role:super_admin,support')->name('deletion-requests.index');
        Route::get('/developers', [DeveloperController::class, 'index'])->middleware('admin.role:super_admin,support')->name('developers.index');
        Route::get('/developers/{developer}', [DeveloperController::class, 'show'])->middleware('admin.role:super_admin,support')->name('developers.show');
        Route::post('/developers/{developer}/toggle', [DeveloperController::class, 'toggle'])->middleware('admin.role:super_admin')->name('developers.toggle');
        Route::post('/developers/{developer}/resend-verification', [DeveloperController::class, 'resendVerification'])->middleware('admin.role:super_admin,support')->name('developers.resend-verification');
        Route::post('/developers/{developer}/password-reset', [DeveloperController::class, 'sendPasswordReset'])->middleware('admin.role:super_admin,support')->name('developers.password-reset');
        Route::post('/developers/{developer}/revoke-keys', [DeveloperController::class, 'revokeKeys'])->middleware('admin.role:super_admin,finance')->name('developers.revoke-keys');
        Route::post('/developers/{developer}/reset-mfa', [DeveloperController::class, 'resetMfa'])->middleware('admin.role:super_admin')->name('developers.reset-mfa');
        Route::get('/developer-webhooks', [AdminDeveloperWebhookController::class, 'index'])->middleware('admin.role:super_admin,support')->name('developer-webhooks.index');
        Route::post('/developer-webhooks/{delivery}/replay', [AdminDeveloperWebhookController::class, 'replay'])->middleware('admin.role:super_admin,finance')->name('developer-webhooks.replay');

        Route::post('/deletion-requests/{deletionRequest}/approve', [DeletionRequestController::class, 'approve'])->middleware('admin.role:super_admin')->name('deletion-requests.approve');
        Route::post('/deletion-requests/{deletionRequest}/reject', [DeletionRequestController::class, 'reject'])->middleware('admin.role:super_admin,support')->name('deletion-requests.reject');

        Route::get('/live-requests/{liveRequest}', [AdminLiveAccessController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support')->name('live-requests.show');
        Route::post('/live-requests/{liveRequest}/approve', [AdminLiveAccessController::class, 'approve'])->middleware('admin.role:super_admin,admin,finance')->name('live-requests.approve');
        Route::post('/live-requests/{liveRequest}/reject', [AdminLiveAccessController::class, 'reject'])->middleware('admin.role:super_admin,admin,finance')->name('live-requests.reject');
        Route::get('/live-requests/{liveRequest}/documents/{document}', [AdminLiveAccessController::class, 'download'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor,support')->name('live-requests.documents.download');

        Route::get('/api-clients', [ApiClientController::class, 'index'])->middleware('admin.role:super_admin')->name('api-clients.index');
        Route::get('/api-clients', [ApiClientController::class, 'index'])->middleware('admin.role:super_admin')->name('api-clients.index');
        Route::get('/api-clients/{client}/edit', [ApiClientController::class, 'edit'])->middleware('admin.role:super_admin')->name('api-clients.edit');
        Route::put('/api-clients/{client}', [ApiClientController::class, 'update'])->middleware('admin.role:super_admin')->name('api-clients.update');

        Route::post('/api-clients', [ApiClientController::class, 'store'])->middleware('admin.role:super_admin')->name('api-clients.store');
        Route::post('/api-clients/{client}/revoke', [ApiClientController::class, 'revoke'])->middleware('admin.role:super_admin')->name('api-clients.revoke');
        Route::post('/api-clients/{client}/signing-secret', [ApiClientController::class, 'rotateSigningSecret'])->middleware('admin.role:super_admin')->name('api-clients.signing-secret');

        Route::get('/webhooks', [WebhookController::class, 'index'])->middleware('admin.role:super_admin,finance,compliance')->name('webhooks.index');
        Route::get('/webhooks/{webhook}', [WebhookController::class, 'show'])->middleware('admin.role:super_admin,finance,compliance')->name('webhooks.show');
        Route::post('/webhooks/{webhook}/replay', [WebhookController::class, 'replay'])->middleware('admin.role:super_admin,finance')->name('webhooks.replay');

        Route::get('/reconciliation', [ReconciliationController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('reconciliation.index');
        Route::post('/reconciliation/provider-statement', [ReconciliationController::class, 'importProviderStatement'])->middleware('admin.role:super_admin,admin,finance')->name('reconciliation.provider-statement');
        Route::get('/risk', [RiskController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.index');
        Route::get('/kyc-review', [KycReviewController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('kyc-review.index');
        Route::get('/legal-requests', [LegalRequestController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('legal-requests.index');
        Route::get('/filings', [FilingController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('filings.index');
        Route::post('/filings', [FilingController::class, 'store'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('filings.store');
        Route::get('/filings/{filing}', [FilingController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('filings.show');
        Route::put('/filings/{filing}', [FilingController::class, 'update'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('filings.update');
        Route::post('/filings/{filing}/submit', [FilingController::class, 'submit'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('filings.submit');
        Route::post('/filings/{filing}/review', [FilingController::class, 'review'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('filings.review');

        Route::post('/legal-requests', [LegalRequestController::class, 'store'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('legal-requests.store');
        Route::get('/legal-requests/{legalRequest}', [LegalRequestController::class, 'show'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('legal-requests.show');
        Route::put('/legal-requests/{legalRequest}', [LegalRequestController::class, 'update'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('legal-requests.update');
        Route::get('/legal-requests/{legalRequest}/evidence', [LegalRequestController::class, 'export'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('legal-requests.evidence');
        Route::post('/legal-requests/{legalRequest}/access-links', [LegalRequestController::class, 'createAccessLink'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('legal-requests.access-links.store');
        Route::post('/legal-requests/{legalRequest}/access-links/{link}/revoke', [LegalRequestController::class, 'revokeAccessLink'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('legal-requests.access-links.revoke');
        Route::post('/legal-requests/{legalRequest}/holds/{hold}/release', [LegalRequestController::class, 'releaseHold'])->middleware('admin.role:super_admin')->name('legal-requests.holds.release');

        Route::get('/risk/alerts', [RiskController::class, 'alerts'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.alerts');
        Route::post('/risk/alerts/{alert}/resolve', [RiskController::class, 'resolveAlert'])->middleware('admin.role:super_admin,admin,finance')->name('risk.alerts.resolve');
        Route::get('/risk/blocklist', [RiskController::class, 'blocklist'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.blocklist');
        Route::post('/risk/blocklist', [RiskController::class, 'storeBlocklist'])->middleware('admin.role:super_admin,admin,compliance')->name('risk.blocklist.store');
        Route::delete('/risk/blocklist/{identity}', [RiskController::class, 'destroyBlocklist'])->middleware('admin.role:super_admin,admin,compliance')->name('risk.blocklist.destroy');
        Route::get('/risk/cases', [RiskController::class, 'cases'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.cases');
        Route::post('/risk/cases', [RiskController::class, 'storeCase'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.cases.store');
        Route::put('/risk/cases/{case}', [RiskController::class, 'updateCase'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.cases.update');
        Route::post('/risk/cases/{case}/file', [RiskController::class, 'fileCase'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.cases.file');
        Route::get('/risk/screenings', [RiskController::class, 'screenings'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.screenings');
        Route::get('/risk/network', [NetworkController::class, 'index'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.network');
        Route::get('/risk/identity-graph', [IdentityGraphController::class, 'index'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.identity-graph');
        Route::get('/risk/payout-destinations', [PayoutIntelligenceController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.payout-destinations');
        Route::post('/risk/payout-destinations/{assessment}/approve', [PayoutIntelligenceController::class, 'approve'])->middleware('admin.role:super_admin,admin,finance')->name('risk.payout-destinations.approve');
        Route::post('/risk/payout-destinations/{assessment}/reject', [PayoutIntelligenceController::class, 'reject'])->middleware('admin.role:super_admin,admin,finance')->name('risk.payout-destinations.reject');
        Route::get('/risk/device-intelligence', [DeviceIntelligenceController::class, 'index'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.device-intelligence');
        Route::get('/risk/email-intelligence', [EmailIntelligenceController::class, 'index'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.email-intelligence');
        Route::get('/risk/disposable-emails', [DisposableEmailDomainController::class, 'index'])->middleware('admin.role:super_admin,admin,compliance,auditor')->name('risk.disposable-emails');
        Route::post('/risk/disposable-emails', [DisposableEmailDomainController::class, 'store'])->middleware('admin.role:super_admin,admin,compliance')->name('risk.disposable-emails.store');
        Route::post('/risk/disposable-emails/{domain}/toggle', [DisposableEmailDomainController::class, 'toggle'])->middleware('admin.role:super_admin,admin,compliance')->name('risk.disposable-emails.toggle');
        Route::get('/risk/watchlist', [FraudWatchlistController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.watchlist');
        Route::post('/risk/watchlist', [FraudWatchlistController::class, 'store'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.watchlist.store');
        Route::post('/risk/watchlist/{entry}/clear', [FraudWatchlistController::class, 'clear'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.watchlist.clear');
        Route::put('/risk/screenings/{screening}', [RiskController::class, 'updateScreening'])->middleware('admin.role:super_admin,admin,finance,compliance')->name('risk.screenings.update');
        Route::get('/risk/approvals', [RiskController::class, 'approvals'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('risk.approvals');
        Route::get('/risk/assurance', [AssuranceController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,compliance,auditor')->name('risk.assurance');
        Route::post('/risk/approvals/{approval}/approve', [RiskController::class, 'approveApproval'])->middleware('admin.role:super_admin,admin,finance')->name('risk.approvals.approve');
        Route::post('/risk/approvals/{approval}/reject', [RiskController::class, 'rejectApproval'])->middleware('admin.role:super_admin,admin,finance')->name('risk.approvals.reject');

        Route::get('/emergency', [EmergencyController::class, 'index'])->middleware('admin.role:super_admin')->name('emergency.index');
        Route::post('/emergency', [EmergencyController::class, 'update'])->middleware('admin.role:super_admin')->name('emergency.update');

        Route::get('/reports', [ReportController::class, 'index'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('reports.index');
        Route::get('/reports/export', [ReportController::class, 'export'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('reports.export');
        Route::get('/ledger', [ReportController::class, 'ledger'])->middleware('admin.role:super_admin,admin,finance,auditor')->name('ledger.index');

        Route::get('/activity', [ActivityLogController::class, 'index'])->middleware('admin.role:super_admin,finance,compliance')->name('activity.index');
        Route::get('/activity/export', [ActivityLogController::class, 'export'])->middleware('admin.role:super_admin,finance,compliance')->name('activity.export');

        Route::get('/settings', [SettingsController::class, 'index'])->middleware('admin.role:super_admin')->name('settings.index');
        Route::get('/settings/changes', [SettingChangeController::class, 'index'])->middleware('admin.role:super_admin')->name('settings.changes');
        Route::post('/settings/changes/{change}/approve', [SettingChangeController::class, 'approve'])->middleware('admin.role:super_admin')->name('settings.changes.approve');
        Route::post('/settings/changes/{change}/reject', [SettingChangeController::class, 'reject'])->middleware('admin.role:super_admin')->name('settings.changes.reject');

        Route::get('/users', [AdminUserController::class, 'index'])->middleware('admin.role:super_admin')->name('users.index');
        Route::get('/users/create', [AdminUserController::class, 'create'])->middleware('admin.role:super_admin')->name('users.create');
        Route::post('/users', [AdminUserController::class, 'store'])->middleware('admin.role:super_admin')->name('users.store');
        Route::get('/users/{admin}/edit', [AdminUserController::class, 'edit'])->middleware('admin.role:super_admin')->name('users.edit');
        Route::put('/users/{admin}', [AdminUserController::class, 'update'])->middleware('admin.role:super_admin')->name('users.update');
        Route::post('/users/{admin}/toggle', [AdminUserController::class, 'toggle'])->middleware('admin.role:super_admin')->name('users.toggle');
        Route::post('/users/{admin}/reset-mfa', [AdminUserController::class, 'resetMfa'])->middleware('admin.role:super_admin')->name('users.reset-mfa');

        Route::put('/settings', [SettingsController::class, 'update'])->middleware('admin.role:super_admin')->name('settings.update');
    });
});
