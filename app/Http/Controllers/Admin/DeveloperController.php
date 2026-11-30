<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\PaymentOrder;
use App\Models\User;
use App\Services\Admin\AuditService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class DeveloperController extends Controller
{
    public function __construct(private readonly AuditService $audit) {}

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $developers = User::query()
            ->where('role', UserRole::Developer->value)
            ->with('liveRequest')
            ->withCount(['apiClients', 'orders'])
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($query) use ($search): void {
                    $query->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('company_name', 'like', '%'.$search.'%');
                });
            })
            ->latest()
            ->paginate(25)
            ->withQueryString();

        return view('admin.developers.index', [
            'developers' => $developers,
            'search' => $search,
        ]);
    }

    public function show(User $developer): View
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        return view('admin.developers.show', [
            'developer' => $developer->load(['liveRequest', 'savedBeneficiaries']),
            'clients' => $developer->accessibleApiClients()->latest()->get(),
            'orders' => PaymentOrder::query()
                ->whereIn('api_client_id', $developer->accessibleApiClients()->pluck('id'))
                ->latest()
                ->limit(25)
                ->get(),
        ]);
    }

    public function toggle(User $developer): RedirectResponse
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        $developer->update(['is_active' => ! $developer->is_active]);

        $this->audit->log(
            $developer->is_active ? 'developer.activated' : 'developer.deactivated',
            ($developer->is_active ? 'Activated ' : 'Deactivated ').'developer '.$developer->email.'.',
            $developer,
        );

        return back()->with('success', 'Developer account updated.');
    }

    public function resendVerification(User $developer): RedirectResponse
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        if ($developer->hasVerifiedEmail()) {
            return back()->with('warning', 'This developer is already verified.');
        }

        $developer->sendEmailVerificationNotification();
        $this->audit->log('developer.verification_resent', 'Resent verification email to '.$developer->email.'.', $developer);

        return back()->with('success', 'Verification email resent.');
    }

    public function sendPasswordReset(User $developer): RedirectResponse
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        Password::broker('users')->sendResetLink(['email' => $developer->email]);
        $this->audit->log('developer.password_reset_sent', 'Sent password reset link to '.$developer->email.'.', $developer);

        return back()->with('success', 'Password reset link sent if the account is eligible.');
    }

    public function revokeKeys(User $developer): RedirectResponse
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        $count = $developer->accessibleApiClients()->where('active', true)->update(['active' => false]);

        $this->audit->log('developer.keys_revoked', 'Revoked '.$count.' API key(s) for '.$developer->email.'.', $developer);

        return back()->with('success', $count.' API key(s) revoked.');
    }

    public function resetMfa(User $developer): RedirectResponse
    {
        abort_unless($developer->role === UserRole::Developer, 404);

        $developer->forceFill([
            'mfa_secret_encrypted' => null,
            'mfa_recovery_codes_encrypted' => null,
            'mfa_enabled' => false,
            'mfa_email_enabled' => false,
        ])->save();

        $this->audit->log('developer.mfa_reset', 'Reset MFA for '.$developer->email.'.', $developer);

        return back()->with('success', 'Developer MFA reset.');
    }
}
