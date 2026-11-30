<?php

namespace App\Services\Risk\Providers;

use App\Models\BlockedIdentity;
use App\Services\Risk\Contracts\BehaviouralIntelligenceInterface;
use App\Services\Risk\DTO\BehaviouralSignal;

class LocalBehaviouralIntelligence implements BehaviouralIntelligenceInterface
{
    public function name(): string
    {
        return 'local';
    }

    public function assess(array $signals): BehaviouralSignal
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
            $score = 100;
            $reasons[] = 'IP address is blocklisted.';
        }

        if (($signals['is_new_device'] ?? false) === true) {
            $score = max($score, 30);
            $reasons[] = 'Device has not been seen on NARA before.';
        }

        $thresholds = (array) config('network.behavioural.thresholds', []);

        if ((int) ($signals['orders_24h'] ?? 0) >= (int) ($thresholds['orders_24h'] ?? 20)) {
            $score = max($score, 60);
            $reasons[] = 'High order velocity from this device in 24 hours.';
        }

        if ((int) ($signals['distinct_beneficiaries'] ?? 0) >= (int) ($thresholds['distinct_beneficiaries'] ?? 3)) {
            $score = max($score, 70);
            $reasons[] = 'One device is creating orders for multiple beneficiaries.';
        }

        if ((int) ($signals['shared_ip_devices'] ?? 0) >= (int) ($thresholds['shared_ip_devices'] ?? 3)) {
            $score = max($score, 55);
            $reasons[] = 'IP address is shared by multiple devices.';
        }

        if ((int) ($signals['api_key_orders_24h'] ?? 0) >= (int) ($thresholds['api_key_orders_24h'] ?? 100)) {
            $score = max($score, 50);
            $reasons[] = 'API key order volume is unusually high in 24 hours.';
        }

        return new BehaviouralSignal($score, $reasons, [
            'orders_24h' => (int) ($signals['orders_24h'] ?? 0),
            'distinct_beneficiaries' => (int) ($signals['distinct_beneficiaries'] ?? 0),
            'shared_ip_devices' => (int) ($signals['shared_ip_devices'] ?? 0),
            'api_key_orders_24h' => (int) ($signals['api_key_orders_24h'] ?? 0),
        ]);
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
