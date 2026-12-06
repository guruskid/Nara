<?php

namespace App\Providers;

use App\Events\OrderExpired;
use App\Listeners\DispatchOrderExpiredWebhook;
use App\Listeners\SendOrderExpiredNotification;
use App\Models\AdminActivityLog;
use App\Models\ComplianceAuditLog;
use App\Services\Audit\AuditChainService;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use App\Services\Settlement\SettlementCountryService;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentProviderManager::class);
    }

    public function boot(): void
    {
        Event::listen(OrderExpired::class, SendOrderExpiredNotification::class);
        Event::listen(OrderExpired::class, DispatchOrderExpiredWebhook::class);

        // Compatibility with MySQL installations that limit index keys to 1000 bytes.
        Schema::defaultStringLength(191);

        // Cloudflare Rocket Loader can reorder/defer module scripts (and break Alpine).
        Vite::useScriptTagAttributes(['data-cfasync' => 'false']);

        // `php artisan dev` already runs the queue listener; run the scheduler
        // alongside it so time-based commands and queued mail both execute.
        if ($this->app->runningInConsole()) {
            DevCommands::artisan('schedule:work', 'scheduler');
        }

        if ($this->app->environment('production') && config('nara.force_https', true)) {
            URL::forceScheme('https');
        }

        Gate::define('manage-settings', fn ($user): bool => (bool) $user?->canManageSettings());
        Gate::define('manage-money', fn ($user): bool => (bool) $user?->canManageMoney());
        Gate::define('view-sensitive', fn ($user): bool => (bool) $user?->canViewSensitiveData());

        View::composer([
            'public.home',
            'orders.create.currency',
            'orders.create.amount',
            'orders.create.beneficiary',
            'orders.create.review',
            'orders.create.verify-email',
        ], function ($view): void {
            $code = (string) request()->attributes->get(
                'visitor_country',
                config('settlement.default_country', 'NG'),
            );

            $view->with('settlementCountry', app(SettlementCountryService::class)->for($code));
        });

        View::composer('layouts.app', function ($view): void {
            $suppress = request()->routeIs(
                'pay.*',
                'orders.*',
                'create.*',
                'sandbox.*',
                'developer.*',
                'admin.*',
                'kyc.*',
                'login',
                'login.*',
                'register',
                'register.*',
                'password.*',
            );

            $view->with('announcement', $suppress ? ['enabled' => false] : app(SettingService::class)->announcement());
        });

        RateLimiter::for('create-order', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('bank-lookup', fn (Request $request): Limit => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('status-poll', fn (Request $request): Limit => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('payer-receipt', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('payer-report', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('kyc-otp', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('kyc-submit', fn (Request $request): Limit => Limit::perMinute(3)->by($request->ip()));
        RateLimiter::for('creator-email-otp', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('portal-login', fn (Request $request): Limit => Limit::perMinute(10)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('admin-login', fn (Request $request): Limit => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('pricing-estimate', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('track-order', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));

        ComplianceAuditLog::created(function (ComplianceAuditLog $log): void {
            app(AuditChainService::class)->append('compliance_audit_log', $log->id, [
                'action' => $log->action,
                'administrator_id' => $log->administrator_id,
                'beneficiary_id' => $log->beneficiary_id,
                'payment_order_id' => $log->payment_order_id,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);
        });

        AdminActivityLog::created(function (AdminActivityLog $log): void {
            app(AuditChainService::class)->append('admin_activity_log', $log->id, [
                'action' => $log->action,
                'admin_user_id' => $log->admin_user_id,
                'subject_type' => $log->subject_type,
                'subject_id' => $log->subject_id,
                'created_at' => $log->created_at?->toIso8601String(),
            ]);
        });
    }
}
