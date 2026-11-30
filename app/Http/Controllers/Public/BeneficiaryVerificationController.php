<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Mail\BeneficiaryOtpCode;
use App\Models\BeneficiaryKycRecord;
use App\Models\BeneficiaryVerificationToken;
use App\Services\Admin\AdminAlertService;
use App\Services\Compliance\BeneficiaryTokenService;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Services\Compliance\Identity\IdentityVerificationService;
use App\Services\Compliance\KycProviderManager;
use App\Services\Compliance\VerifiedEmailService;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\View\View;

class BeneficiaryVerificationController extends Controller
{
    public function __construct(
        private readonly BeneficiaryTokenService $tokens,
        private readonly BeneficiaryVerificationService $verification,
        private readonly KycProviderManager $providers,
        private readonly SettingService $settings,
        private readonly AdminAlertService $alerts,
        private readonly IdentityVerificationService $identity,
        private readonly VerifiedEmailService $verifiedEmails,
    ) {}

    public function show(Request $request, string $token): View
    {
        $record = $this->tokens->findUsable($token);

        if ($record === null) {
            return view('public.beneficiary-verify-invalid');
        }

        $email = $record->beneficiary->email();
        $unlocked = (bool) $request->session()->get($this->sessionKey($record));

        if (! $unlocked && filled($email) && $this->verifiedEmails->isVerified($request, (string) $email)) {
            $request->session()->put($this->sessionKey($record), true);
            $unlocked = true;
        }

        $otpSent = false;
        $sendFailed = false;

        if (! $unlocked) {
            if (blank($email)) {
                $sendFailed = true;
            } else {
                $otpSent = Cache::has($this->otpKey($record));

                if (! $otpSent) {
                    $otpSent = $this->issueOtp($record);
                    $sendFailed = ! $otpSent;
                }
            }
        }

        return view('public.beneficiary-verify', [
            'token' => $token,
            'record' => $record,
            'beneficiary' => $record->beneficiary,
            'order' => $record->order,
            'unlocked' => $unlocked,
            'otpSent' => $otpSent,
            'sendFailed' => $sendFailed,
        ]);
    }

    public function sendOtp(Request $request, string $token): RedirectResponse
    {
        $record = $this->tokens->findUsable($token);

        if ($record === null) {
            return back()->withErrors(['code' => 'This verification link is no longer valid.']);
        }

        $email = $record->beneficiary->email();

        if (blank($email)) {
            return back()->withErrors(['code' => 'No email is available for this beneficiary. Contact support.']);
        }

        if ($this->verifiedEmails->isVerified($request, (string) $email)) {
            $request->session()->put($this->sessionKey($record), true);

            return back()->with('status', 'Your email is already confirmed. Continue below.');
        }

        if (! $this->issueOtp($record)) {
            return back()->withErrors(['code' => 'We could not send the verification code. Try again shortly.']);
        }

        return back()->with('status', 'A verification code has been sent to the email on file.');
    }

    public function unlock(Request $request, string $token): RedirectResponse
    {
        $record = $this->tokens->findUsable($token);

        if ($record === null) {
            return back()->withErrors(['code' => 'This verification link is no longer valid.']);
        }

        $validated = $request->validate([
            'code' => ['required', 'digits:6'],
        ]);

        $key = $this->otpKey($record);
        $payload = Cache::get($key);

        if (! is_array($payload)) {
            return back()->withErrors(['code' => 'Request a new verification code.']);
        }

        $max = max(1, $this->settings->int('beneficiary_kyc_max_attempts', (int) config('compliance.beneficiary_kyc.max_attempts', 5)));

        if ((int) ($payload['attempts'] ?? 0) >= $max) {
            Cache::forget($key);

            return back()->withErrors(['code' => 'Too many attempts. Request a new code.']);
        }

        if (! hash_equals((string) $payload['hash'], hash('sha256', $validated['code']))) {
            $payload['attempts'] = (int) ($payload['attempts'] ?? 0) + 1;
            Cache::put($key, $payload, now()->addMinutes(10));

            return back()->withErrors(['code' => 'That code is not correct.']);
        }

        Cache::forget($key);

        $email = (string) $record->beneficiary->email();

        if ($email !== '') {
            $this->verifiedEmails->remember($email, $request);
        }

        $request->session()->put($this->sessionKey($record), true);

        return redirect()->route('beneficiary.verify.show', ['token' => $token]);
    }

    public function submit(Request $request, string $token): RedirectResponse|View
    {
        $record = $this->tokens->findUsable($token);

        if ($record === null) {
            return redirect()->route('beneficiary.verify.show', ['token' => $token]);
        }

        if (! $request->session()->get($this->sessionKey($record))) {
            $email = $record->beneficiary->email();

            if (blank($email) || ! $this->verifiedEmails->isVerified($request, (string) $email)) {
                return redirect()->route('beneficiary.verify.show', ['token' => $token]);
            }

            $request->session()->put($this->sessionKey($record), true);
        }

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:190'],
            'date_of_birth' => ['required', 'date', 'before_or_equal:'.now()->subYears(18)->toDateString()],
            'phone' => ['required', 'string', 'max:30'],
            'address' => ['required', 'string', 'max:500'],
            'id_type' => ['required', 'in:nin,bvn,passport,drivers_license'],
            'id_number' => ['required', 'string', 'max:80'],
            'id_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'consent' => ['accepted'],
        ], [
            'date_of_birth.before_or_equal' => 'You must be at least 18 years old to complete KYC.',
        ]);

        $beneficiary = $record->beneficiary;
        $path = $request->file('id_document')?->storeAs(
            'beneficiary-kyc/'.$beneficiary->beneficiary_uuid,
            Str::uuid()->toString().'.'.$request->file('id_document')->getClientOriginalExtension(),
            'local',
        );

        if ($path === false || $path === null) {
            return back()->withErrors(['id_document' => 'We could not store the document. Try again.']);
        }

        $kycRecord = BeneficiaryKycRecord::query()->create([
            'beneficiary_id' => $beneficiary->id,
            'provider' => $this->providers->driver()->name(),
            'verification_type' => 'identity',
            'verification_status' => 'pending',
            'full_name' => $validated['full_name'],
            'date_of_birth_encrypted' => $validated['date_of_birth'],
            'phone_encrypted' => $validated['phone'],
            'address_encrypted' => $validated['address'],
            'id_type' => $validated['id_type'],
            'id_number_encrypted' => $validated['id_number'],
            'document_path' => $path,
            'document_mime' => $request->file('id_document')->getMimeType(),
            'submitted_at' => now(),
            'metadata' => ['source' => 'beneficiary_portal'],
        ]);

        $beneficiary->update([
            'full_name' => $validated['full_name'],
            'phone_encrypted' => $validated['phone'],
            'phone_hash' => hash('sha256', preg_replace('/\D+/', '', $validated['phone'])),
            'date_of_birth_encrypted' => $validated['date_of_birth'],
            'kyc_status' => 'pending',
        ]);

        $result = $this->providers->driver()->startVerification($beneficiary, $kycRecord, [
            'beneficiary_id' => $beneficiary->id,
            'full_name' => $validated['full_name'],
            'date_of_birth' => $validated['date_of_birth'],
            'phone' => $validated['phone'],
            'address' => $validated['address'],
            'id_type' => $validated['id_type'],
            'id_number' => $validated['id_number'],
        ]);

        $kycRecord->update([
            'provider_reference' => $result->providerReference,
            'verification_status' => $result->isVerified() ? 'verified' : ($result->isRejected() ? 'rejected' : 'pending'),
            'completed_at' => $result->isVerified() || $result->isRejected() ? now() : null,
            'metadata' => [
                'source' => 'beneficiary_portal',
                'provider_status' => $result->status,
                'message' => $result->message,
            ],
        ]);

        $this->identity->run($beneficiary, array_values(array_unique([
            $validated['id_type'] === 'bvn' ? 'bvn' : ($validated['id_type'] === 'nin' ? 'nin' : 'document'),
            'document',
            'liveness',
        ])), [
            'id_type' => $validated['id_type'],
            'full_name' => $validated['full_name'],
        ]);

        if (! $result->isVerified() && ! $result->isRejected()) {
            $this->alerts->send('Beneficiary KYC submitted for review', [
                'Beneficiary: '.($beneficiary->full_name ?: $beneficiary->account_name),
                'Beneficiary ID: '.$beneficiary->id,
                'Provider: '.$this->providers->driver()->name(),
                'Provider status: '.$result->status,
                'Open Admin → KYC review to inspect the submission and decide.',
            ], ['super_admin', 'finance', 'compliance']);
        }

        if ($result->isVerified()) {
            $this->verification->approve($beneficiary, null, 'KYC provider verified identity.');
        } elseif ($result->isRejected()) {
            $this->verification->reject($beneficiary, null, $result->message ?? 'KYC provider rejected the verification.');
        }

        $this->tokens->markUsed($record);

        return view('public.beneficiary-verify-submitted', ['pending' => ! $result->isVerified() && ! $result->isRejected()]);
    }

    private function sessionKey(BeneficiaryVerificationToken $record): string
    {
        return 'beneficiary_kyc_unlocked_'.$record->token_hash;
    }

    private function otpKey(BeneficiaryVerificationToken $record): string
    {
        return 'beneficiary_kyc_otp_'.$record->token_hash;
    }

    private function issueOtp(BeneficiaryVerificationToken $record): bool
    {
        $email = $record->beneficiary->email();

        if (blank($email)) {
            return false;
        }

        $code = (string) random_int(100000, 999999);
        $key = $this->otpKey($record);

        Cache::put($key, [
            'hash' => hash('sha256', $code),
            'attempts' => 0,
        ], now()->addMinutes($this->settings->int('beneficiary_kyc_otp_expiry_minutes', (int) config('compliance.beneficiary_kyc.otp_expiry_minutes', 10))));

        try {
            Mail::to($email)->queue(new BeneficiaryOtpCode($code));

            return true;
        } catch (\Throwable $exception) {
            Cache::forget($key);

            Log::warning('Beneficiary OTP email failed', ['beneficiary_id' => $record->beneficiary_id, 'message' => $exception->getMessage()]);

            return false;
        }
    }
}
