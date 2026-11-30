<?php

use App\Http\Middleware\AssignDeviceToken;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\AuthenticateApiClient;
use App\Http\Middleware\BlockReadOnlyWrites;
use App\Http\Middleware\EnsureAdminIpAllowlist;
use App\Http\Middleware\EnsureAdminMfa;
use App\Http\Middleware\EnsureAdminRole;
use App\Http\Middleware\EnsureAdminSessionVersion;
use App\Http\Middleware\EnsureApiScope;
use App\Http\Middleware\EnsureComingSoon;
use App\Http\Middleware\EnsureDeveloper;
use App\Http\Middleware\EnsureNotInMaintenance;
use App\Http\Middleware\EnsureUserSessionVersion;
use App\Http\Middleware\ResolveVisitorCountry;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerifyApiSignature;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn (Request $request): string => $request->is('admin') || $request->is('admin/*') ? route('admin.login') : ($request->is('developer') || $request->is('developer/*') ? route('login') : route('home')));
        $middleware->append(SecurityHeaders::class);
        $middleware->append(AssignDeviceToken::class);
        $middleware->append(ResolveVisitorCountry::class);
        $middleware->append(AssignRequestId::class);
        $middleware->append(EnsureComingSoon::class);
        $middleware->alias([
            'admin.ip' => EnsureAdminIpAllowlist::class,
            'admin.mfa' => EnsureAdminMfa::class,
            'admin.session' => EnsureAdminSessionVersion::class,
            'api.client' => AuthenticateApiClient::class,
            'api.scope' => EnsureApiScope::class,
            'api.signature' => VerifyApiSignature::class,
            'developer' => EnsureDeveloper::class,
            'admin.role' => EnsureAdminRole::class,
            'admin.readonly' => BlockReadOnlyWrites::class,
            'maintenance' => EnsureNotInMaintenance::class,
            'user.session' => EnsureUserSessionVersion::class,
        ]);
        $middleware->validateCsrfTokens(except: [
            'webhooks/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
