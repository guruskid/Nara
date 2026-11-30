<?php

namespace App\Http\Controllers\Developer;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\DeveloperLiveDocument;
use App\Models\DeveloperLiveRequest;
use App\Models\User;
use App\Rules\Turnstile;
use App\Services\Admin\AdminAlertService;
use App\Services\Risk\ScreeningService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LiveAccessController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->hasLiveAccess()) {
            return redirect()->route('developer.dashboard')->with('success', 'Live access is already approved.');
        }

        $pending = $user->liveRequest()->where('status', 'pending')->first();

        if ($pending !== null) {
            return redirect()->route('developer.dashboard')->with('warning', 'Your live access request is already under review.');
        }

        return view('developer.live-access', ['user' => $user]);
    }

    public function store(Request $request, AdminAlertService $alerts, ScreeningService $screening): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->hasVerifiedEmail()) {
            throw ValidationException::withMessages([
                'legal_name' => 'Verify your email address before applying for live access.',
            ]);
        }

        if ($user->hasLiveAccess() || $user->liveRequest()->where('status', 'pending')->exists()) {
            return redirect()->route('developer.dashboard')->with('warning', 'A live access request already exists.');
        }

        $validated = $request->validate([
            'legal_name' => ['required', 'string', 'max:160'],
            'business_type' => ['required', 'string', 'max:100'],
            'country' => ['required', 'string', 'size:2'],
            'website' => ['nullable', 'url', 'max:190'],
            'registration_number' => ['required', 'string', 'max:80'],
            'tax_id' => ['nullable', 'string', 'max:80'],
            'representative_name' => ['required', 'string', 'max:120'],
            'representative_role' => ['required', 'string', 'max:100'],
            'representative_email' => ['required', 'email:rfc', 'max:190'],
            'representative_phone' => ['required', 'string', 'max:30'],
            'representative_id_type' => ['required', 'string', 'max:60'],
            'representative_id_number' => ['required', 'string', 'max:80'],
            'expected_monthly_volume' => ['required', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'volume_currency' => ['required', 'string', 'in:NGN,USD,GHS,KES,ZAR,XOF,XAF,EGP,MAD'],
            'currencies' => ['required', 'array', 'min:1'],
            'currencies.*' => ['string', 'max:5', Rule::in(array_column(Currency::cases(), 'value'))],
            'use_case' => ['required', 'string', 'min:30', 'max:3000'],
            'company_registration_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'cac_status_report' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'representative_id_document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'proof_of_address' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'authorization_letter' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:10240'],
            'terms_accepted' => ['accepted'],
            'cf-turnstile-response' => Turnstile::rules(),
        ]);

        $volume = Money::fromDecimal(
            $validated['expected_monthly_volume'],
            Currency::from($validated['volume_currency']),
        );

        $storedPaths = [];

        try {
            $liveRequest = DB::transaction(function () use ($request, $user, $validated, $volume, &$storedPaths): DeveloperLiveRequest {
                $liveRequest = DeveloperLiveRequest::create([
                    'user_id' => $user->id,
                    'status' => 'pending',
                    'legal_name' => $validated['legal_name'],
                    'business_type' => $validated['business_type'],
                    'country' => strtoupper($validated['country']),
                    'website' => $validated['website'] ?? null,
                    'registration_number_encrypted' => $validated['registration_number'],
                    'tax_id_encrypted' => $validated['tax_id'] ?? null,
                    'representative_name' => $validated['representative_name'],
                    'representative_role' => $validated['representative_role'],
                    'representative_email' => $validated['representative_email'],
                    'representative_phone_encrypted' => $validated['representative_phone'],
                    'representative_id_type' => $validated['representative_id_type'],
                    'representative_id_number_encrypted' => $validated['representative_id_number'],
                    'expected_monthly_volume_minor' => $volume->minor,
                    'volume_currency' => $volume->currency->value,
                    'currencies' => array_values(array_unique($validated['currencies'])),
                    'use_case' => $validated['use_case'],
                ]);

                $documents = [
                    'company_registration_document' => 'company_registration',
                    'cac_status_report' => 'cac_status_report',
                    'representative_id_document' => 'representative_id',
                    'proof_of_address' => 'proof_of_address',
                    'authorization_letter' => 'authorization_letter',
                ];

                foreach ($documents as $field => $type) {
                    $file = $request->file($field);

                    if ($file === null) {
                        continue;
                    }

                    $path = $file->storeAs(
                        'developer-live-documents/'.$user->id,
                        Str::uuid()->toString().'.'.$file->getClientOriginalExtension(),
                        'local',
                    );

                    if ($path === false) {
                        throw new \RuntimeException('Unable to store uploaded document.');
                    }

                    $storedPaths[] = $path;

                    DeveloperLiveDocument::create([
                        'developer_live_request_id' => $liveRequest->id,
                        'type' => $type,
                        'original_name' => $file->getClientOriginalName(),
                        'path' => $path,
                        'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                        'size' => $file->getSize() ?: 0,
                        'uploaded_at' => now(),
                    ]);
                }

                $user->update(['live_access_status' => 'pending', 'live_access_rejection_reason' => null]);

                return $liveRequest;
            });
        } catch (\Throwable $exception) {
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $exception;
        }

        $screening->screen('developer_live_request', $liveRequest->id, $liveRequest->legal_name, [
            'developer' => $user->email,
            'country' => $liveRequest->country,
            'business_type' => $liveRequest->business_type,
        ]);

        $alerts->send('New live access request', [
            'Developer: '.$user->name.' <'.$user->email.'>',
            'Business: '.$liveRequest->legal_name,
            'Country: '.$liveRequest->country,
            'Use case: '.mb_substr($liveRequest->use_case, 0, 500),
            'Review the KYB/KYC documents before approving live keys.',
        ], ['super_admin', 'finance', 'support']);

        return redirect()->route('developer.dashboard')
            ->with('success', 'Live access request submitted. NARA will review your KYB/KYC information and contact you.');
    }
}
