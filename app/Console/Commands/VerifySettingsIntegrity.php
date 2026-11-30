<?php

namespace App\Console\Commands;

use App\Models\SettingChangeLog;
use App\Services\Admin\AdminAlertService;
use App\Services\Admin\SettingChangeService;
use App\Services\SettingService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class VerifySettingsIntegrity extends Command
{
    protected $signature = 'nara:verify-settings';

    protected $description = 'Detect sensitive KYC/risk settings that differ from the last approved value or code default';

    public function handle(SettingService $settings, SettingChangeService $changes, AdminAlertService $alerts): int
    {
        $keys = [
            'beneficiary_kyc_threshold_NGN_minor',
            'beneficiary_kyc_threshold_USD_minor',
            'beneficiary_kyc_mandatory',
            'beneficiary_kyc_token_expiry_hours',
            'beneficiary_kyc_max_attempts',
            'beneficiary_kyc_reverification_days',
            'settlement_auto_release_enabled',
            'manual_review_threshold_minor',
        ];

        $mismatches = [];

        foreach ($keys as $key) {
            $log = SettingChangeLog::query()
                ->where('key', $key)
                ->latest('id')
                ->first();

            $expected = $log?->new_value;

            if ($expected === null) {
                $expected = $changes->codeDefault($key);
            }

            $actual = $settings->get($key, $expected);
            $normalize = fn (mixed $value): string => json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if ($normalize($actual) !== $normalize($expected)) {
                $mismatches[$key] = ['expected' => $expected, 'actual' => $actual];
            }
        }

        if ($mismatches === []) {
            Cache::forget('nara.settings.integrity_signature');
            $this->info('Sensitive settings match the approved values.');

            return self::SUCCESS;
        }

        $signature = hash('sha256', (string) json_encode($mismatches));
        $this->warn('Sensitive settings differ from approved values: '.implode(', ', array_keys($mismatches)));

        if (Cache::get('nara.settings.integrity_signature') !== $signature) {
            $alerts->send('Sensitive settings integrity alert', [
                'The following settings differ from the last approved value or code default:',
                implode(', ', array_keys($mismatches)),
                'Review Admin → Settings → Approvals & history immediately.',
            ], ['super_admin']);

            Cache::put('nara.settings.integrity_signature', $signature, now()->addHours(6));
        }

        return self::FAILURE;
    }
}
