<?php

namespace App\Http\Middleware;

use App\Models\ApiClient;
use App\Models\ApiRequestLog;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateApiClient
{
    public function handle(Request $request, Closure $next): Response
    {
        $rawKey = (string) ($request->header('X-API-Key') ?: $request->bearerToken());

        if ($rawKey === '') {
            return response()->json([
                'message' => 'Missing API key. Send X-API-Key or Authorization: Bearer <key>.',
            ], 401);
        }

        $client = ApiClient::findByRawKey($rawKey);

        if ($client === null) {
            return response()->json(['message' => 'Invalid or inactive API key.'], 401);
        }

        if ($client->isExpired()) {
            return response()->json(['message' => 'This API key has expired.'], 401);
        }

        if (! $client->isIpAllowed($request->ip())) {
            return response()->json(['message' => 'This API key is not allowed from your IP address.'], 403);
        }

        $maxAttempts = max(1, (int) $client->rate_limit_per_minute);
        $limiterKey = 'api-client:'.$client->id.':'.($request->ip() ?? 'unknown');

        $allowed = RateLimiter::attempt($limiterKey, $maxAttempts, fn (): bool => true, 60);

        $remaining = RateLimiter::remaining($limiterKey, $maxAttempts);
        $resetIn = max(1, RateLimiter::availableIn($limiterKey));

        $limitHeaders = [
            'X-RateLimit-Limit' => (string) $maxAttempts,
            'X-RateLimit-Remaining' => (string) max(0, $remaining),
            'X-RateLimit-Reset' => (string) now()->addSeconds($resetIn)->timestamp,
        ];

        if (! $allowed) {
            return response()->json([
                'message' => 'API rate limit exceeded.',
                'limit_per_minute' => $maxAttempts,
                'retry_after' => $resetIn,
            ], 429)->withHeaders($limitHeaders + ['Retry-After' => (string) $resetIn]);
        }

        $client->forceFill([
            'last_used_at' => now(),
            'last_used_ip' => $request->ip(),
        ])->saveQuietly();

        $request->attributes->set('api_client', $client);

        $startedAt = microtime(true);
        $response = $next($request);

        ApiRequestLog::create([
            'api_client_id' => $client->id,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'status_code' => $response->getStatusCode(),
            'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        foreach ($limitHeaders as $name => $value) {
            $response->headers->set($name, $value);
        }

        return $response;
    }
}
