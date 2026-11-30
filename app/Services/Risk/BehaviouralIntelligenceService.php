<?php

namespace App\Services\Risk;

use App\Models\BehaviouralAssessment;
use App\Models\DeviceProfile;
use App\Models\PaymentOrder;

final class BehaviouralIntelligenceService
{
    public function __construct(
        private readonly BehaviouralIntelligenceManager $providers,
    ) {}

    /**
     * @return array{score: int, reasons: array<int, string>, signals: array<string, mixed>, provider: string}
     */
    public function assessOrder(PaymentOrder $order): array
    {
        $deviceHash = trim((string) ($order->device_hash ?? ''));
        $ip = trim((string) (($order->metadata['ip'] ?? '') ?: ''));
        $ipHash = $ip !== '' ? hash('sha256', $ip) : null;
        $userAgent = trim((string) (($order->metadata['user_agent'] ?? '') ?: ''));
        $userAgentHash = $userAgent !== '' ? hash('sha256', mb_strtolower($userAgent)) : null;

        $thresholds = (array) config('network.behavioural.thresholds', []);
        $newDeviceMinutes = (int) ($thresholds['new_device_minutes'] ?? 10);

        $isNewDevice = false;

        if ($deviceHash !== '') {
            $profile = DeviceProfile::query()->firstOrCreate(
                ['device_hash' => $deviceHash],
                [
                    'ip_hash' => $ipHash,
                    'user_agent_hash' => $userAgentHash,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                ],
            );

            $isNewDevice = $profile->first_seen_at !== null
                && $profile->first_seen_at->greaterThanOrEqualTo(now()->subMinutes(max(1, $newDeviceMinutes)));

            $profile->update([
                'ip_hash' => $ipHash ?: $profile->ip_hash,
                'user_agent_hash' => $userAgentHash ?: $profile->user_agent_hash,
                'request_count' => $profile->request_count + 1,
                'order_count' => $profile->order_count + 1,
                'last_seen_at' => now(),
            ]);
        }

        $orders24h = $deviceHash !== ''
            ? PaymentOrder::query()
                ->where('device_hash', $deviceHash)
                ->where('created_at', '>=', now()->subDay())
                ->count()
            : 0;

        $distinctBeneficiaries = $deviceHash !== ''
            ? PaymentOrder::query()
                ->where('device_hash', $deviceHash)
                ->where('created_at', '>=', now()->subDay())
                ->distinct()
                ->count('beneficiary_id')
            : 0;

        $sharedIpDevices = $ipHash !== null
            ? DeviceProfile::query()
                ->where('ip_hash', $ipHash)
                ->distinct()
                ->count('device_hash')
            : 0;

        $apiKeyOrders24h = $order->api_client_id !== null
            ? PaymentOrder::query()
                ->where('api_client_id', $order->api_client_id)
                ->where('created_at', '>=', now()->subDay())
                ->count()
            : 0;

        $signals = [
            'device_hash' => $deviceHash,
            'ip' => $ip,
            'is_new_device' => $isNewDevice,
            'orders_24h' => $orders24h,
            'distinct_beneficiaries' => $distinctBeneficiaries,
            'shared_ip_devices' => $sharedIpDevices,
            'api_key_orders_24h' => $apiKeyOrders24h,
        ];

        $result = $this->providers->driver()->assess($signals);

        $score = max(0, min(100, $result->score));
        $reasons = array_values(array_unique($result->reasons));

        BehaviouralAssessment::query()->create([
            'payment_order_id' => $order->id,
            'device_hash' => $deviceHash !== '' ? $deviceHash : null,
            'ip_hash' => $ipHash,
            'risk_score' => $score,
            'risk_level' => match (true) {
                $score >= 85 => 'critical',
                $score >= 70 => 'high',
                $score >= 50 => 'elevated',
                $score >= 30 => 'medium',
                default => 'low',
            },
            'triggered_rules' => $reasons,
            'assessed_at' => now(),
        ]);

        return [
            'score' => $score,
            'reasons' => $reasons,
            'signals' => $signals,
            'provider' => $this->providers->driver()->name(),
        ];
    }
}
