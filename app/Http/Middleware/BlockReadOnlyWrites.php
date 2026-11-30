<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BlockReadOnlyWrites
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin !== null && $admin->role->isReadOnly() && ! $request->isMethodSafe()) {
            abort(403, 'This administrator role is read-only.');
        }

        return $next($request);
    }
}
