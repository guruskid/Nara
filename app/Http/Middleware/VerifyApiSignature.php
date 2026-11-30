<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class VerifyApiSignature
{
    public function handle(Request $request, Closure $next): Response
    {
        $client = $request->attributes->get('api_client');

        if ($client === null || ! $client->require_request_signing) {
            return $next($request);
        }

        $timestamp = (int) $request->header('X-NARA-Timestamp', 0);
        $nonce = (string) $request->header('X-NARA-Nonce', '');
        $signature = (string) $request->header('X-NARA-Signature', '');
        $secret = $client->signingSecret();

        if ($secret === null || $timestamp <= 0 || abs(time() - $timestamp) > 300 || $signature === '') {
            return response()->json(['message' => 'A valid signed request is required.'], 401);
        }

        if (preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $nonce) !== 1) {
            return response()->json(['message' => 'A valid request nonce is required.'], 401);
        }

        $path = '/'.ltrim($request->path(), '/');
        $query = $request->getQueryString();
        $canonical = implode("\n", [
            (string) $timestamp,
            $nonce,
            strtoupper($request->method()),
            $path.($query !== null && $query !== '' ? '?'.$query : ''),
            $request->getContent(),
        ]);

        if (! hash_equals(hash_hmac('sha256', $canonical, $secret), $signature)) {
            return response()->json(['message' => 'Invalid request signature.'], 401);
        }

        if (! Cache::add('api-signature:'.$client->id.':'.$nonce, true, now()->addMinutes(10))) {
            return response()->json(['message' => 'This request nonce has already been used.'], 401);
        }

        return $next($request);
    }
}
