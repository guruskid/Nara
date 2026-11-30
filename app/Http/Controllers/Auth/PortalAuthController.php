<?php

namespace App\Http\Controllers\Auth;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\Turnstile;
use App\Services\Auth\EmailOtpService;
use App\Support\Totp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class PortalAuthController extends Controller
{
    public function __construct(private readonly EmailOtpService $emailOtp) {}

    public function showLogin(): View|RedirectResponse
    {
        if (auth('admin')->check()) {
            return redirect()->route('admin.dashboard');
        }

        if (auth()->check()) {
            return redirect()->route('developer.dashboard');
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $email = mb_strtolower($validated['email']);
        $user = User::query()->where('email', $email)->where('is_active', true)->first();

        if ($user === null || ! Hash::check($validated['password'], $user->password)) {
            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }

        if (! $user->isDeveloper()) {
            return back()->withErrors([
                'email' => 'This account is not a developer account.',
            ])->onlyInput('email');
        }

        if ($user->hasMfa()) {
            $request->session()->put('developer_mfa_pending_id', $user->id);
            $request->session()->put('developer_mfa_remember', $request->boolean('remember'));

            return redirect()->route('login.mfa.challenge');
        }

        $this->completeLogin($user, $request);

        return redirect($this->safeIntended('/developer', route('developer.dashboard')));
    }

    public function showMfaChallenge(Request $request): View|RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        $emailCodeSent = false;
        $emailError = null;

        if ($user->mfa_email_enabled && ! $user->mfa_enabled && ! $this->emailOtp->hasActiveCode('developer', $user->id)) {
            try {
                $this->emailOtp->send('developer', $user->id, $user->email, $user->name);
                $emailCodeSent = true;
            } catch (\Throwable $exception) {
                $emailError = $exception->getMessage();
            }
        }

        return view('auth.developer-mfa-challenge', [
            'email' => $user->email,
            'emailMasked' => $this->maskEmail($user->email),
            'totpEnabled' => $user->mfa_enabled,
            'emailEnabled' => $user->mfa_email_enabled,
            'emailCodeSent' => $emailCodeSent || $this->emailOtp->hasActiveCode('developer', $user->id),
            'emailError' => $emailError,
        ]);
    }

    public function verifyMfaChallenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);

        $user = $this->pendingUser($request);

        if ($user === null) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        if (! $this->verifyCode($user, (string) $request->input('code'))) {
            return back()->withErrors(['code' => 'That code did not match. Try again or use a recovery code.']);
        }

        $remember = (bool) $request->session()->pull('developer_mfa_remember', false);
        $request->session()->forget('developer_mfa_pending_id');
        $this->completeLogin($user, $request, $remember);

        return redirect($this->safeIntended('/developer', route('developer.dashboard')));
    }

    public function sendEmailCode(Request $request): RedirectResponse
    {
        $user = $this->pendingUser($request);

        if ($user === null || ! $user->mfa_email_enabled) {
            return redirect()->route('login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        try {
            $this->emailOtp->send('developer', $user->id, $user->email, $user->name);
        } catch (\Throwable $exception) {
            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        return back()->with('status', 'A new code has been sent to '.$this->maskEmail($user->email).'.');
    }

    private function pendingUser(Request $request): ?User
    {
        $id = $request->session()->get('developer_mfa_pending_id');

        if (! is_int($id) && ! ctype_digit((string) $id)) {
            return null;
        }

        $user = User::query()->whereKey((int) $id)->where('is_active', true)->first();

        if ($user === null || ! $user->hasMfa()) {
            $request->session()->forget('developer_mfa_pending_id');

            return null;
        }

        return $user;
    }

    private function verifyCode(User $user, string $code): bool
    {
        if ($user->mfa_enabled && Totp::verify((string) $user->mfaSecret(), $code)) {
            return true;
        }

        if ($user->mfa_email_enabled && $this->emailOtp->verify('developer', $user->id, $code)) {
            return true;
        }

        if (! $user->mfa_enabled) {
            return false;
        }

        $codes = $user->recoveryCodes();
        $index = array_search(strtoupper($code), $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->update(['mfa_recovery_codes_encrypted' => array_values($codes)]);

        return true;
    }

    private function completeLogin(User $user, Request $request, bool $remember = false): void
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('user_session_version', $user->session_version);
        $user->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($name, 0, 2);

        return $visible.str_repeat('•', max(2, mb_strlen($name) - 2)).'@'.$domain;
    }

    private function safeIntended(string $prefix, string $fallback): string
    {
        $intended = session()->pull('url.intended');

        if (is_string($intended) && str_starts_with($intended, url($prefix))) {
            return $intended;
        }

        return $fallback;
    }

    public function showRegister(): View|RedirectResponse
    {
        if (auth()->check()) {
            return redirect()->route('developer.dashboard');
        }

        return view('auth.register');
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['nullable', 'string', 'max:120'],
            'email' => ['required', 'email:rfc', 'max:190', 'unique:users,email', 'unique:admin_users,email'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
            'terms_accepted' => ['accepted'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'email' => mb_strtolower($validated['email']),
            'password' => $validated['password'],
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        $user->sendEmailVerificationNotification();

        Auth::login($user);
        $request->session()->regenerate();
        $request->session()->put('user_session_version', $user->session_version);

        return redirect()->route('developer.dashboard')
            ->with('success', 'Welcome to NARA Developers. Create a sandbox API key to get started.');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
