<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\SettingChangeLog;
use App\Models\SettingChangeRequest;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SettingChangeService
{
    public function __construct(private readonly AdminAlertService $alerts) {}

    /**
     * @param  array<string, array<string, mixed>>  $changes
     */
    public function sensitiveChanges(array $changes): array
    {
        return array_filter($changes, fn (string $key): bool => $this->isSensitive($key), ARRAY_FILTER_USE_KEY);
    }

    public function isSensitive(string $key): bool
    {
        return in_array($key, [
            'beneficiary_kyc_threshold_NGN_minor',
            'beneficiary_kyc_threshold_USD_minor',
            'beneficiary_kyc_mandatory',
            'beneficiary_kyc_token_expiry_hours',
            'beneficiary_kyc_max_attempts',
            'beneficiary_kyc_reverification_days',
            'settlement_auto_release_enabled',
            'manual_review_threshold_minor',
        ], true) || str_starts_with($key, 'beneficiary_kyc_threshold_');
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes
     */
    public function validateFloors(array $changes): void
    {
        foreach ($changes as $key => $change) {
            $new = $change['new'] ?? null;

            if (str_starts_with($key, 'beneficiary_kyc_threshold_')) {
                $currency = strtoupper(str_replace(['beneficiary_kyc_threshold_', '_minor'], '', $key));
                $floor = (int) (config('compliance.beneficiary_kyc.minimum_thresholds_minor.'.$currency)
                    ?? config('compliance.beneficiary_kyc.minimum_thresholds_minor.default', 10000000));

                if ((int) $new < $floor) {
                    throw ValidationException::withMessages([
                        'settings.'.$key => 'The KYC threshold cannot be lower than the code-defined floor of '.$floor.' minor units without a code deployment.',
                    ]);
                }
            }

            if ($key === 'beneficiary_kyc_token_expiry_hours' && ((int) $new < 1 || (int) $new > 720)) {
                throw ValidationException::withMessages(['settings.'.$key => 'KYC token expiry must be between 1 and 720 hours.']);
            }

            if ($key === 'beneficiary_kyc_max_attempts' && ((int) $new < 1 || (int) $new > 20)) {
                throw ValidationException::withMessages(['settings.'.$key => 'KYC attempts must be between 1 and 20.']);
            }

            if ($key === 'beneficiary_kyc_reverification_days' && (int) $new < 30) {
                throw ValidationException::withMessages(['settings.'.$key => 'Reverification interval cannot be less than 30 days.']);
            }
        }
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes
     */
    public function request(array $changes, AdminUser $requester): SettingChangeRequest
    {
        $this->validateFloors($changes);

        $request = SettingChangeRequest::query()->create([
            'changes' => $changes,
            'status' => 'pending',
            'requested_by_admin_id' => $requester->id,
        ]);

        $this->alerts->send('Sensitive settings change requires approval', [
            'Requested by: '.$requester->email,
            'Keys: '.implode(', ', array_keys($changes)),
            'A different administrator must approve or reject this change.',
        ], ['super_admin']);

        return $request;
    }

    /**
     * @param  array<string, array<string, mixed>>  $changes
     */
    public function apply(array $changes, ?AdminUser $admin, string $source = 'admin', string $reason = ''): void
    {
        foreach ($changes as $key => $change) {
            $old = $change['old'] ?? null;
            $new = $change['new'] ?? null;

            SystemSetting::query()->updateOrCreate(
                ['key' => $key],
                [
                    'value' => $new,
                    'type' => $change['type'] ?? 'string',
                    'group' => $change['group'] ?? 'general',
                    'label' => $change['label'] ?? $key,
                    'description' => $change['description'] ?? null,
                    'is_public' => (bool) ($change['public'] ?? false),
                    'updated_by_admin_id' => $admin?->id,
                ],
            );

            SettingChangeLog::query()->create([
                'administrator_id' => $admin?->id,
                'key' => $key,
                'old_value' => $old,
                'new_value' => $new,
                'source' => $source,
                'reason' => $reason,
            ]);
        }
    }

    public function approve(SettingChangeRequest $request, AdminUser $approver): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This settings request is no longer pending.']);
        }

        if ($request->requested_by_admin_id === $approver->id) {
            throw ValidationException::withMessages(['approval' => 'A different administrator must approve this settings change.']);
        }

        $this->validateFloors((array) $request->changes);

        DB::transaction(function () use ($request, $approver): void {
            $this->apply((array) $request->changes, $approver, 'admin_approved', 'Approved sensitive settings change');

            $request->update([
                'status' => 'approved',
                'reviewed_by_admin_id' => $approver->id,
                'reviewed_at' => now(),
            ]);
        });

        $this->alerts->send('Sensitive settings change approved', [
            'Approved by: '.$approver->email,
            'Keys: '.implode(', ', array_keys((array) $request->changes)),
        ], ['super_admin']);
    }

    public function reject(SettingChangeRequest $request, AdminUser $admin, string $notes): void
    {
        if ($request->status !== 'pending') {
            throw ValidationException::withMessages(['approval' => 'This settings request is no longer pending.']);
        }

        if ($request->requested_by_admin_id === $admin->id) {
            throw ValidationException::withMessages(['approval' => 'A different administrator must reject this settings change.']);
        }

        $request->update([
            'status' => 'rejected',
            'reviewed_by_admin_id' => $admin->id,
            'reviewed_at' => now(),
            'notes' => $notes,
        ]);

        $this->alerts->send('Sensitive settings change rejected', [
            'Rejected by: '.$admin->email,
            'Notes: '.mb_substr($notes, 0, 500),
        ], ['super_admin']);
    }

    public function codeDefault(string $key): mixed
    {
        return match ($key) {
            'beneficiary_kyc_threshold_NGN_minor' => config('compliance.beneficiary_kyc.thresholds_minor.NGN'),
            'beneficiary_kyc_threshold_USD_minor' => config('compliance.beneficiary_kyc.thresholds_minor.USD'),
            'beneficiary_kyc_mandatory' => config('compliance.beneficiary_kyc.mandatory'),
            'beneficiary_kyc_token_expiry_hours' => config('compliance.beneficiary_kyc.token_expiry_hours'),
            'beneficiary_kyc_max_attempts' => config('compliance.beneficiary_kyc.max_attempts'),
            'beneficiary_kyc_reverification_days' => config('compliance.beneficiary_kyc.reverification_days'),
            'settlement_auto_release_enabled' => config('compliance.beneficiary_kyc.auto_release'),
            'manual_review_threshold_minor' => 200000000,
            default => null,
        };
    }
}
