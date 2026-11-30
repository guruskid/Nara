<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureApiScope
{
    public function handle(Request $request, Closure $next, string ...$scopes): Response
    {
        $client = $request->attributes->get('api_client');

        if ($client === null) {
            return response()->json(['message' => 'API authentication is required.'], 401);
        }

        foreach ($scopes as $scope) {
            if (! $client->hasScope($scope)) {
                return response()->json([
                    'message' => 'This API key is missing the ['.$scope.'] scope.',
                    'required_scope' => $scope,
                ], 403);
            }
        }

        return $next($request);
    }
}
