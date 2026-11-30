<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminIpAllowlist
{
    public function handle(Request $request, Closure $next): Response
    {
        $allowed = (array) config('nara.security.admin_ip_allowlist', []);

        if ($allowed === []) {
            return $next($request);
        }

        $ip = (string) $request->ip();

        foreach ($allowed as $range) {
            if ($ip !== '' && IpUtils::checkIp($ip, (string) $range)) {
                return $next($request);
            }
        }

        abort(403, 'Admin access is not allowed from this IP address.');
    }
}
