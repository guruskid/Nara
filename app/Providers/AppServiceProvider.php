<?php

namespace App\Providers;

use App\Services\Payments\PaymentProviderManager;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PaymentProviderManager::class);
    }

    public function boot(): void
    {
        // Compatibility with MySQL installations that limit index keys to 1000 bytes.
        Schema::defaultStringLength(191);

        if ($this->app->environment('production') && config('nara.force_https', true)) {
            URL::forceScheme('https');
        }

        Gate::define('manage-settings', fn ($user): bool => (bool) $user?->canManageSettings());
        Gate::define('manage-money', fn ($user): bool => (bool) $user?->canManageMoney());
        Gate::define('view-sensitive', fn ($user): bool => (bool) $user?->canViewSensitiveData());

        RateLimiter::for('create-order', fn (Request $request): Limit => Limit::perMinute(10)->by($request->ip()));
        RateLimiter::for('bank-lookup', fn (Request $request): Limit => Limit::perMinute(15)->by($request->ip()));
        RateLimiter::for('status-poll', fn (Request $request): Limit => Limit::perMinute(120)->by($request->ip()));
        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(300)->by($request->ip()));
        RateLimiter::for('payer-receipt', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('password-reset', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('portal-login', fn (Request $request): Limit => Limit::perMinute(10)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('admin-login', fn (Request $request): Limit => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('email')).'|'.$request->ip()));
        RateLimiter::for('contact', fn (Request $request): Limit => Limit::perMinute(5)->by($request->ip()));
        RateLimiter::for('pricing-estimate', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('track-order', fn (Request $request): Limit => Limit::perMinute(30)->by($request->ip()));
    }
}
