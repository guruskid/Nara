<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAdminSessionVersion
{
    public function handle(Request $request, Closure $next): Response
    {
        $admin = $request->user('admin');

        if ($admin === null) {
            return $next($request);
        }

        $sessionVersion = (int) $request->session()->get('admin_session_version', 0);

        if ($sessionVersion !== (int) $admin->session_version) {
            auth('admin')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('admin.login')
                ->withErrors(['email' => 'Your admin session was revoked. Sign in again.']);
        }

        return $next($request);
    }
}
