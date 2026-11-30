<?php

namespace App\Services\Risk;

use App\Models\Beneficiary;
use App\Models\PaymentOrder;
use Illuminate\Support\Facades\DB;

final class NetworkIntelligenceService
{
    public function __construct(private readonly DeviceIntelligenceManager $devices) {}

    /**
     * @return array{score: int, reasons: array<int, string>, signals: array<string, mixed>}
     */
    public function assessOrder(PaymentOrder $order): array
    {
        $deviceHash = (string) ($order->device_hash ?? '');
        $ip = (string) (($order->metadata['ip'] ?? '') ?: '');
        $emailHash = (string) ($order->creator_email_hash ?? '');
        $bankHash = (string) ($order->beneficiary?->account_number_hash ?? '');

        $sharedDeviceAccounts = $deviceHash !== ''
            ? PaymentOrder::query()->where('device_hash', $deviceHash)->distinct()->count('beneficiary_id')
            : 0;

        $sharedIpAccounts = $ip !== ''
            ? PaymentOrder::query()->where('metadata->ip', $ip)->distinct()->count('beneficiary_id')
            : 0;

        $sharedBankAccounts = $bankHash !== ''
            ? Beneficiary::query()->where('account_number_hash', $bankHash)->distinct()->count('beneficiary_uuid')
            : 0;

        $sharedEmailAccounts = $emailHash !== ''
            ? PaymentOrder::query()->where('creator_email_hash', $emailHash)->distinct()->count('beneficiary_id')
            : 0;

        $device = $this->devices->driver()->assess([
            'device_hash' => $deviceHash,
            'ip' => $ip,
            'shared_device_accounts' => $sharedDeviceAccounts,
            'shared_ip_accounts' => $sharedIpAccounts,
        ]);

        $score = $device->score;
        $reasons = $device->reasons;

        if ($sharedBankAccounts >= (int) config('network.thresholds.shared_bank_accounts', 2)) {
            $score = max($score, 70);
            $reasons[] = 'Bank account is linked to multiple beneficiary profiles.';
        }

        if ($sharedEmailAccounts >= (int) config('network.thresholds.shared_email_accounts', 3)) {
            $score = max($score, 55);
            $reasons[] = 'Email is linked to multiple beneficiary profiles.';
        }

        return [
            'score' => $score,
            'reasons' => array_values(array_unique($reasons)),
            'signals' => [
                'shared_device_accounts' => $sharedDeviceAccounts,
                'shared_ip_accounts' => $sharedIpAccounts,
                'shared_bank_accounts' => $sharedBankAccounts,
                'shared_email_accounts' => $sharedEmailAccounts,
                'provider' => $this->devices->driver()->name(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function clusters(): array
    {
        return [
            'devices' => PaymentOrder::query()
                ->select('device_hash')
                ->selectRaw('COUNT(DISTINCT beneficiary_id) as accounts')
                ->selectRaw('COUNT(*) as orders')
                ->whereNotNull('device_hash')
                ->groupBy('device_hash')
                ->havingRaw('accounts > 1')
                ->orderByDesc('accounts')
                ->limit(25)
                ->get(),
            'ips' => DB::table('payment_orders')
                ->selectRaw("JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.ip')) as ip")
                ->selectRaw('COUNT(DISTINCT beneficiary_id) as accounts')
                ->selectRaw('COUNT(*) as orders')
                ->whereNotNull('metadata')
                ->groupBy('ip')
                ->havingRaw('accounts > 1')
                ->orderByDesc('accounts')
                ->limit(25)
                ->get(),
            'bank_accounts' => Beneficiary::query()
                ->select('account_number_hash')
                ->selectRaw('COUNT(*) as accounts')
                ->groupBy('account_number_hash')
                ->havingRaw('accounts > 1')
                ->orderByDesc('accounts')
                ->limit(25)
                ->get(),
            'emails' => PaymentOrder::query()
                ->select('creator_email_hash')
                ->selectRaw('COUNT(DISTINCT beneficiary_id) as accounts')
                ->selectRaw('COUNT(*) as orders')
                ->whereNotNull('creator_email_hash')
                ->groupBy('creator_email_hash')
                ->havingRaw('accounts > 1')
                ->orderByDesc('accounts')
                ->limit(25)
                ->get(),
        ];
    }
}
