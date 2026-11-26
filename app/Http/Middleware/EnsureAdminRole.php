<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminRole
{
    /**
     * @param  array<int, string>  $roles
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $admin = $request->user('admin');

        if ($admin === null) {
            return redirect()->route('admin.login');
        }

        if ($roles !== [] && ! in_array($admin->role->value, $roles, true)) {
            abort(403, 'Your administrator role does not permit this action.');
        }

        return $next($request);
    }
}
