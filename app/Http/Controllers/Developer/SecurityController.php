<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ConfirmMfaRequest;
use App\Models\User;
use App\Support\Totp;
use App\Support\TotpQrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function index(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('developer.security', [
            'user' => $user,
            'totpEnabled' => $user->mfa_enabled,
            'emailEnabled' => $user->mfa_email_enabled,
            'recoveryCodesCount' => count($user->recoveryCodes()),
        ]);
    }

    public function revokeOtherSessions(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->increment('session_version');

        $request->session()->put('user_session_version', $user->fresh()->session_version);

        return redirect()->route('developer.security')->with('success', 'All other sessions have been signed out.');
    }

    public function showMfaSetup(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->mfa_enabled) {
            return redirect()->route('developer.security')->with('success', 'Authenticator app is already enabled.');
        }

        $secret = $request->session()->get('developer_mfa_setup_secret');

        if (! is_string($secret) || $secret === '') {
            $secret = Totp::generateSecret();
            $request->session()->put('developer_mfa_setup_secret', $secret);
            $request->session()->put('developer_mfa_setup_codes', Totp::recoveryCodes());
        }

        $uri = Totp::provisioningUri('NARA Developers', $user->email, $secret);

        return view('auth.developer-mfa-setup', [
            'secret' => $secret,
            'uri' => $uri,
            'qr' => TotpQrCode::dataUri($uri),
        ]);
    }

    public function storeMfaSetup(ConfirmMfaRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $secret = (string) $request->session()->get('developer_mfa_setup_secret');
        $codes = (array) $request->session()->get('developer_mfa_setup_codes', []);

        if ($secret === '' || ! Totp::verify($secret, $request->validated('code'))) {
            return back()->withErrors(['code' => 'That code did not match. Check your authenticator time and try again.']);
        }

        $user->update([
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'mfa_recovery_codes_encrypted' => array_values($codes),
            'mfa_confirmed_at' => now(),
        ]);

        $request->session()->forget(['developer_mfa_setup_secret', 'developer_mfa_setup_codes']);
        $request->session()->flash('mfa_recovery_codes', $codes);

        return redirect()->route('developer.security')
            ->with('success', 'Authenticator app enabled. Store your recovery codes securely.');
    }

    public function skipMfaSetup(Request $request): RedirectResponse
    {
        $request->session()->forget(['developer_mfa_setup_secret', 'developer_mfa_setup_codes']);

        return redirect()->route('developer.security')->with('warning', 'Authenticator setup skipped. You can enable it later.');
    }

    public function enableEmailMfa(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);

        /** @var User $user */
        $user = $request->user();
        $user->update(['mfa_email_enabled' => true]);

        return redirect()->route('developer.security')->with('success', 'Email authentication enabled.');
    }

    public function disableEmailMfa(Request $request): RedirectResponse
    {
        $request->validate(['current_password' => ['required', 'current_password']]);

        /** @var User $user */
        $user = $request->user();
        $user->update(['mfa_email_enabled' => false]);

        return redirect()->route('developer.security')->with('success', 'Email authentication disabled.');
    }
}
