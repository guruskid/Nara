<?php

namespace App\Http\Middleware;

use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureComingSoon
{
    public function __construct(private readonly SettingService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->settings->bool('coming_soon_enabled', false)) {
            return $next($request);
        }

        if ($this->isExempt($request)) {
            return $next($request);
        }

        if ($request->is('api/*') || $request->expectsJson()) {
            return response()->json([
                'message' => 'NARA is not yet available. Please check back soon.',
            ], 503);
        }

        if ($request->isMethod('GET') || $request->isMethod('HEAD')) {
            return response()->view('public.coming-soon', ['lockdown' => true]);
        }

        return response()->view('public.coming-soon', ['lockdown' => true], 503);
    }

    private function isExempt(Request $request): bool
    {
        return $request->is(
            'admin',
            'admin/*',
            'coming-soon',
            'webhooks/*',
            'up',
            'api/v1/health',
            'verify-beneficiary/*',
        );
    }
}
