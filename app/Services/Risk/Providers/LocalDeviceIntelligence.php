<?php

namespace App\Services\Risk\Providers;

use App\Models\BlockedIdentity;
use App\Services\Risk\Contracts\DeviceIntelligenceInterface;
use App\Services\Risk\DTO\DeviceAssessment;

class LocalDeviceIntelligence implements DeviceIntelligenceInterface
{
    public function name(): string
    {
        return 'local';
    }

    public function assess(array $signals): DeviceAssessment
    {
        $score = 0;
        $reasons = [];

        $device = (string) ($signals['device_hash'] ?? '');
        $ip = (string) ($signals['ip'] ?? '');

        if ($device !== '' && $this->blocked('device', $device)) {
            $score = 100;
            $reasons[] = 'Device hash is blocklisted.';
        }

        if ($ip !== '' && $this->blocked('ip', hash('sha256', $ip))) {
            $score = max($score, 100);
            $reasons[] = 'IP address is blocklisted.';
        }

        $sharedDevices = (int) ($signals['shared_device_accounts'] ?? 0);
        $sharedIps = (int) ($signals['shared_ip_accounts'] ?? 0);
        $deviceThreshold = (int) config('network.thresholds.shared_device_accounts', 3);
        $ipThreshold = (int) config('network.thresholds.shared_ip_accounts', 3);

        if ($sharedDevices >= $deviceThreshold) {
            $score = max($score, 60);
            $reasons[] = 'Device is shared by multiple beneficiary accounts.';
        }

        if ($sharedIps >= $ipThreshold) {
            $score = max($score, 50);
            $reasons[] = 'IP address is shared by multiple beneficiary accounts.';
        }

        return new DeviceAssessment($score, $reasons, ['shared_device_accounts' => $sharedDevices, 'shared_ip_accounts' => $sharedIps]);
    }

    private function blocked(string $type, string $value): bool
    {
        return BlockedIdentity::query()
            ->where('type', $type)
            ->where('value_hash', $value)
            ->where('active', true)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }
}
