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

        if (! $admin->hasMfa() && ! (bool) config('nara.security.require_admin_mfa', false)) {
            return $next($request);
        }

        if (! $admin->hasMfa()) {
            return redirect()->route('admin.mfa.setup')
                ->with('warning', 'Multi-factor authentication is required before accessing the admin console.');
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
