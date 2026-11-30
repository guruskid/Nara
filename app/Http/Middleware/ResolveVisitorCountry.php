<?php

namespace App\Http\Middleware;

use App\Services\Settlement\SettlementCountryService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveVisitorCountry
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(
            'visitor_country',
            app(SettlementCountryService::class)->detect($request),
        );

        return $next($request);
    }
}
