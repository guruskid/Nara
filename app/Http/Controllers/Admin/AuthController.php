<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AdminLoginRequest;
use App\Http\Requests\Admin\ConfirmMfaRequest;
use App\Models\AdminUser;
use App\Services\Admin\AuditService;
use App\Services\Auth\EmailOtpService;
use App\Support\Totp;
use App\Support\TotpQrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuditService $audit,
        private readonly EmailOtpService $emailOtp,
    ) {}

    public function showLogin(Request $request): View|RedirectResponse
    {
        $intended = $this->intendedRoute($request);

        if (auth('admin')->check()) {
            return redirect($intended ?? route('admin.dashboard'));
        }

        if ($intended !== null) {
            $request->session()->put('url.intended', $intended);
        }

        return view('auth.admin-login');
    }

    public function login(AdminLoginRequest $request): RedirectResponse
    {
        $admin = AdminUser::query()->where('email', $request->validated('email'))->where('is_active', true)->first();

        if ($admin === null || ! Hash::check($request->validated('password'), $admin->password)) {
            $this->audit->log('admin.login_failed', 'Failed administrator sign-in attempt.', null, [
                'email' => $request->validated('email'),
            ], null, $request);

            return back()->withErrors(['email' => 'These credentials do not match our records.'])->onlyInput('email');
        }

        if ($admin->hasMfa()) {
            $request->session()->put('admin_mfa_pending_id', $admin->id);
            $request->session()->put('admin_mfa_pending_at', now()->toIso8601String());

            return redirect()->route('admin.mfa.challenge')->with('status', 'Enter the code from your authenticator app.');
        }

        $this->completeLogin($admin, $request);

        return redirect()->intended(route('admin.dashboard'))
            ->with('warning', 'MFA is not enabled on this account. Enable it in security settings.');
    }

    public function showMfaChallenge(Request $request): View|RedirectResponse
    {
        $admin = $this->pendingAdmin($request);

        if ($admin === null) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        $emailCodeSent = false;
        $emailError = null;

        if ($admin->mfa_email_enabled && ! $admin->mfa_enabled && ! $this->emailOtp->hasActiveCode('admin', $admin->id)) {
            try {
                $this->emailOtp->send('admin', $admin->id, $admin->email, $admin->name);
                $emailCodeSent = true;
            } catch (\Throwable $exception) {
                $emailError = $exception->getMessage();
            }
        }

        return view('auth.admin-mfa-challenge', [
            'email' => $admin->email,
            'emailMasked' => $this->maskEmail($admin->email),
            'totpEnabled' => $admin->mfa_enabled,
            'emailEnabled' => $admin->mfa_email_enabled,
            'emailCodeSent' => $emailCodeSent || $this->emailOtp->hasActiveCode('admin', $admin->id),
            'emailError' => $emailError,
        ]);
    }

    public function verifyMfaChallenge(Request $request): RedirectResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:12']]);

        $admin = $this->pendingAdmin($request);

        if ($admin === null) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        if (! $this->verifyCode($admin, (string) $request->input('code'), $request)) {
            return back()->withErrors(['code' => 'That authenticator code did not match. Try again or use a recovery code.']);
        }

        $request->session()->forget(['admin_mfa_pending_id', 'admin_mfa_pending_at']);
        $this->completeLogin($admin, $request);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function showMfaSetup(Request $request): View|RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        if ($admin->mfa_enabled) {
            return redirect()->route('admin.dashboard');
        }

        $secret = $request->session()->get('mfa_setup_secret');

        if (! is_string($secret) || $secret === '') {
            $secret = Totp::generateSecret();
            $request->session()->put('mfa_setup_secret', $secret);
            $request->session()->put('mfa_setup_codes', Totp::recoveryCodes());
        }

        $uri = Totp::provisioningUri('NARA Admin', $admin->email, $secret);

        return view('auth.admin-mfa-setup', [
            'secret' => $secret,
            'uri' => $uri,
            'qr' => TotpQrCode::dataUri($uri),
        ]);
    }

    public function storeMfaSetup(ConfirmMfaRequest $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $secret = (string) $request->session()->get('mfa_setup_secret');
        $codes = (array) $request->session()->get('mfa_setup_codes', []);

        if ($secret === '' || ! Totp::verify($secret, $request->validated('code'))) {
            return back()->withErrors(['code' => 'That code did not match. Check your authenticator time and try again.']);
        }

        $admin->update([
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'mfa_recovery_codes_encrypted' => array_values($codes),
        ]);

        $request->session()->forget(['mfa_setup_secret', 'mfa_setup_codes']);
        $request->session()->put('admin_mfa_verified', true);
        $request->session()->flash('mfa_recovery_codes', $codes);

        $this->audit->log('admin.mfa_enabled', 'Administrator enabled multi-factor authentication.', $admin);

        return redirect()->intended(route('admin.dashboard'))
            ->with('success', 'Multi-factor authentication is enabled. Store your recovery codes securely.');
    }

    public function skipMfaSetup(Request $request): RedirectResponse
    {
        $request->session()->forget(['mfa_setup_secret', 'mfa_setup_codes']);

        return redirect()->route('admin.dashboard')
            ->with('warning', 'MFA setup skipped. You can enable it later from Security settings.');
    }

    private function pendingAdmin(Request $request): ?AdminUser
    {
        $id = $request->session()->get('admin_mfa_pending_id');

        if (! is_int($id) && ! ctype_digit((string) $id)) {
            return null;
        }

        $admin = AdminUser::query()->whereKey((int) $id)->where('is_active', true)->first();

        if ($admin === null || ! $admin->hasMfa()) {
            $request->session()->forget(['admin_mfa_pending_id', 'admin_mfa_pending_at']);

            return null;
        }

        return $admin;
    }

    private function verifyCode(AdminUser $admin, string $code, Request $request): bool
    {
        if ($admin->mfa_enabled && Totp::verify((string) $admin->mfaSecret(), $code)) {
            return true;
        }

        if ($admin->mfa_email_enabled && $this->emailOtp->verify('admin', $admin->id, $code)) {
            return true;
        }

        if (! $admin->mfa_enabled) {
            return false;
        }

        $recoveryCodes = $admin->recoveryCodes();
        $index = array_search(strtoupper($code), $recoveryCodes, true);

        if ($index === false) {
            $this->audit->log('admin.mfa_failed', 'Invalid administrator MFA code.', $admin, [], $admin, $request);

            return false;
        }

        unset($recoveryCodes[$index]);
        $admin->update(['mfa_recovery_codes_encrypted' => array_values($recoveryCodes)]);
        $this->audit->log('admin.recovery_code_used', 'Administrator signed in with a recovery code.', $admin, [], $admin, $request);

        return true;
    }

    public function sendEmailCode(Request $request): RedirectResponse
    {
        $admin = $this->pendingAdmin($request);

        if ($admin === null || ! $admin->mfa_email_enabled) {
            return redirect()->route('admin.login')->withErrors(['email' => 'Your sign-in session expired. Please sign in again.']);
        }

        try {
            $this->emailOtp->send('admin', $admin->id, $admin->email, $admin->name);
        } catch (\Throwable $exception) {
            return back()->withErrors(['code' => $exception->getMessage()]);
        }

        return back()->with('status', 'A new code has been sent to '.$this->maskEmail($admin->email).'.');
    }

    private function completeLogin(AdminUser $admin, Request $request): void
    {
        auth('admin')->login($admin, false);
        $request->session()->regenerate();
        $request->session()->put('admin_mfa_verified', $admin->hasMfa());
        $request->session()->put('admin_session_version', $admin->session_version);

        $admin->update([
            'last_login_at' => now(),
            'last_login_ip' => $request->ip(),
        ]);

        $this->audit->log('admin.login', 'Administrator signed in.', $admin, [], $admin, $request);
    }

    private function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($name, 0, 2);

        return $visible.str_repeat('•', max(2, mb_strlen($name) - 2)).'@'.$domain;
    }

    private function intendedRoute(Request $request): ?string
    {
        return match ((string) $request->query('next')) {
            'api-clients' => route('admin.api-clients.index'),
            'settings' => route('admin.settings.index'),
            default => null,
        };
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $admin->increment('session_version');

        $request->session()->put('admin_session_version', $admin->fresh()->session_version);

        $this->audit->log('admin.sessions_revoked', 'Revoked all other administrator sessions.', $admin);

        return redirect()->route('admin.security')->with('success', 'All other admin sessions have been signed out.');
    }

    public function showSecurity(Request $request): View
    {
        /** @var AdminUser $admin */
        $admin = $request->user('admin');

        return view('auth.admin-security', [
            'admin' => $admin,
            'totpEnabled' => $admin->mfa_enabled,
            'emailEnabled' => $admin->mfa_email_enabled,
            'recoveryCodesCount' => count($admin->recoveryCodes()),
        ]);
    }

    public function enableEmailMfa(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:admin'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $admin->update(['mfa_email_enabled' => true]);
        $request->session()->put('admin_mfa_verified', true);

        $this->audit->log('admin.email_mfa_enabled', 'Administrator enabled email MFA.', $admin);

        return redirect()->route('admin.security')->with('success', 'Email authentication enabled. You can use emailed codes or your authenticator app.');
    }

    public function disableEmailMfa(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password:admin'],
        ]);

        /** @var AdminUser $admin */
        $admin = $request->user('admin');
        $admin->update(['mfa_email_enabled' => false]);

        if (! $admin->hasMfa()) {
            $request->session()->put('admin_mfa_verified', false);
        }

        $this->audit->log('admin.email_mfa_disabled', 'Administrator disabled email MFA.', $admin);

        return redirect()->route('admin.security')->with('success', 'Email authentication disabled.');
    }

    public function logout(Request $request): RedirectResponse
    {
        $admin = auth('admin')->user();
        $this->audit->log('admin.logout', 'Administrator signed out.', $admin, [], $admin, $request);

        auth('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
