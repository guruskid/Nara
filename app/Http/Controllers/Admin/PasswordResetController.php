<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use App\Rules\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('auth.admin-forgot-password');
    }

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $status = Password::broker('admins')->sendResetLink([
            'email' => mb_strtolower($validated['email']),
        ]);

        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => 'Please wait before requesting another password reset email.']);
        }

        // Never reveal whether an administrator account exists.
        return back()->with('status', 'If that email belongs to a NARA administrator, a reset link has been sent.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.admin-reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $status = Password::broker('admins')->reset(
            [
                'email' => mb_strtolower($validated['email']),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (AdminUser $admin, string $password): void {
                $admin->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('admin.login')
                ->with('status', 'Your admin password has been reset. Sign in with the new password.');
        }

        return back()->withErrors(['email' => __($status)])->onlyInput('email');
    }
}
