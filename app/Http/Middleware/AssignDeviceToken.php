<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AssignDeviceToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->cookie('nara_did');

        if ($token === '' || strlen($token) > 100) {
            $token = (string) Str::uuid();
            Cookie::queue('nara_did', $token, 60 * 24 * 365, '/', null, $request->isSecure(), true, false, 'lax');
        }

        $request->attributes->set('device_hash', hash('sha256', $token));

        return $next($request);
    }
}
