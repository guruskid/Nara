<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('auth.forgot-password');
    }

    public function send(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $status = Password::sendResetLink(['email' => mb_strtolower($validated['email'])]);

        if ($status === Password::RESET_LINK_SENT) {
            return back()->with('status', 'If that email belongs to a NARA developer account, a password reset link has been sent.');
        }

        if ($status === Password::RESET_THROTTLED) {
            return back()->withErrors(['email' => 'Please wait before requesting another password reset email.']);
        }

        // Do not reveal whether an account exists.
        return back()->with('status', 'If that email belongs to a NARA developer account, a password reset link has been sent.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $status = Password::reset(
            [
                'email' => mb_strtolower($validated['email']),
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
                'token' => $validated['token'],
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                Auth::login($user);
                request()->session()->put('user_session_version', $user->session_version);
            },
        );

        if ($status === Password::PASSWORD_RESET) {
            $request->session()->regenerate();

            return redirect()->route('developer.dashboard')
                ->with('success', 'Your password has been reset.');
        }

        return back()->withErrors(['email' => __($status)])->onlyInput('email');
    }
}
