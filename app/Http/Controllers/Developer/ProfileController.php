<?php

namespace App\Http\Controllers\Developer;

use App\Http\Controllers\Controller;
use App\Models\AccountDeletionRequest;
use App\Models\User;
use App\Services\Admin\AdminAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('developer.profile', [
            'user' => $user,
            'deletionRequest' => $user->deletionRequests()->where('status', 'pending')->latest()->first(),
        ]);
    }

    public function export(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->load(['apiClients', 'liveRequest', 'savedBeneficiaries']);

        $orders = $user->orders()
            ->latest()
            ->limit(1000)
            ->get()
            ->map(fn ($order): array => [
                'reference' => $order->public_reference,
                'status' => $order->status->value,
                'collection_currency' => $order->collection_currency->value,
                'collection_amount' => $order->collection_amount,
                'settlement_currency' => $order->settlement_currency->value,
                'paid_at' => $order->paid_at?->toIso8601String(),
                'settled_at' => $order->settled_at?->toIso8601String(),
                'created_at' => $order->created_at?->toIso8601String(),
            ]);

        $payload = [
            'exported_at' => now()->toIso8601String(),
            'account' => [
                'name' => $user->name,
                'email' => $user->email,
                'company_name' => $user->company_name,
                'phone' => $user->phone,
                'role' => $user->role->value,
                'live_access_status' => $user->live_access_status,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'created_at' => $user->created_at?->toIso8601String(),
            ],
            'api_clients' => $user->apiClients->map(fn ($client): array => [
                'name' => $client->name,
                'environment' => $client->environment,
                'active' => $client->active,
                'rate_limit_per_minute' => $client->rate_limit_per_minute,
                'last_used_at' => $client->last_used_at?->toIso8601String(),
                'created_at' => $client->created_at?->toIso8601String(),
            ])->all(),
            'live_access_request' => $user->liveRequest?->only([
                'legal_name', 'business_type', 'country', 'website', 'status',
                'expected_monthly_volume_minor', 'volume_currency', 'currencies',
                'use_case', 'reviewed_at', 'created_at',
            ]),
            'saved_beneficiaries' => $user->savedBeneficiaries->map(fn ($beneficiary): array => [
                'bank_name' => $beneficiary->bank_name,
                'bank_code' => $beneficiary->bank_code,
                'account_name' => $beneficiary->account_name,
                'account_number_masked' => $beneficiary->maskedAccountNumber(),
                'created_at' => $beneficiary->created_at?->toIso8601String(),
            ])->all(),
            'payment_orders' => $orders->all(),
        ];

        return response()->json($payload, 200, [
            'Content-Disposition' => 'attachment; filename="nara-data-export-'.$user->id.'.json"',
        ]);
    }

    public function requestDeletion(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if ($user->deletionRequests()->where('status', 'pending')->exists()) {
            return back()->with('warning', 'A deletion request is already pending review.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:1000'],
            'confirm_deletion' => ['accepted'],
        ]);

        AccountDeletionRequest::query()->create([
            'user_id' => $user->id,
            'reason' => $validated['reason'] ?? null,
            'status' => 'pending',
            'requested_at' => now(),
        ]);

        app(AdminAlertService::class)->send('Account deletion requested', [
            'Developer: '.$user->name.' <'.$user->email.'>',
            'Reason: '.mb_substr((string) ($validated['reason'] ?? 'not provided'), 0, 500),
            'Review and confirm the request in the admin console.',
        ], ['super_admin', 'support']);

        return back()->with('success', 'Your deletion request has been submitted for review. Your account stays active until it is processed.');
    }

    public function cancelDeletion(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->deletionRequests()->where('status', 'pending')->update(['status' => 'cancelled']);

        return back()->with('success', 'Deletion request cancelled.');
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'company_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => [
                'required', 'email:rfc', 'max:190',
                Rule::unique('users', 'email')->ignore($user->id),
                Rule::unique('admin_users', 'email'),
            ],
        ]);

        $emailChanged = mb_strtolower($validated['email']) !== $user->email;

        $user->fill([
            'name' => $validated['name'],
            'company_name' => $validated['company_name'] ?? null,
            'phone' => $validated['phone'] ?? null,
            'email' => mb_strtolower($validated['email']),
        ]);

        if ($emailChanged) {
            $user->email_verified_at = null;
        }

        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        return redirect()->route('developer.profile')
            ->with('success', $emailChanged ? 'Profile updated. Verify your new email address.' : 'Profile updated.');
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:10', 'confirmed'],
        ]);

        /** @var User $user */
        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            return back()->withErrors(['current_password' => 'The current password is incorrect.']);
        }

        $user->update(['password' => $validated['password']]);

        return redirect()->route('developer.profile')->with('success', 'Password changed. Use the new password next time you sign in.');
    }
}
