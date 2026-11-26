<?php

namespace App\Http\Middleware;

use App\Services\SettingService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureNotInMaintenance
{
    public function __construct(private readonly SettingService $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->maintenanceMode() && ! $request->is('admin/*')) {
            return response()->view('errors.maintenance', [], 503);
        }

        return $next($request);
    }
}
