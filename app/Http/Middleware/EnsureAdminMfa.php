<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin === null) {
            return redirect()->route('admin.login');
        }

        if (! $admin->hasMfa()) {
            return $next($request);
        }

        if (! $request->session()->get('admin_mfa_verified')) {
            auth('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Please sign in again and complete multi-factor authentication.']);
        }

        return $next($request);
    }
}
