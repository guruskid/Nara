<?php

namespace App\Services\Risk;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Models\BlockedIdentity;
use App\Models\ComplianceAuditLog;
use App\Models\FraudWatchlistEntry;
use App\Models\FraudWatchlistIdentity;
use App\Models\IdentityLink;
use App\Models\PaymentOrder;
use App\Services\Compliance\BeneficiaryVerificationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class FraudWatchlistService
{
    public function __construct(
        private readonly BeneficiaryVerificationService $verification,
    ) {}

    public function confirm(Beneficiary $beneficiary, AdminUser $admin, string $reason): FraudWatchlistEntry
    {
        return DB::transaction(function () use ($beneficiary, $admin, $reason): FraudWatchlistEntry {
            $entry = FraudWatchlistEntry::query()->create([
                'beneficiary_id' => $beneficiary->id,
                'beneficiary_uuid' => $beneficiary->beneficiary_uuid,
                'reason' => $reason,
                'status' => 'active',
                'confirmed_by_admin_id' => $admin->id,
                'confirmed_at' => now(),
            ]);

            $identities = $this->identities($beneficiary);

            foreach ($identities as $identity) {
                $blockedId = null;

                if ($identity['block']) {
                    $blocked = BlockedIdentity::query()->updateOrCreate(
                        [
                            'type' => $identity['type'],
                            'value_hash' => $identity['hash'],
                        ],
                        [
                            'label' => 'Watchlist #'.$entry->id,
                            'reason' => 'Confirmed fraud watchlist #'.$entry->id.': '.$reason,
                            'active' => true,
                            'created_by_admin_id' => $admin->id,
                            'expires_at' => null,
                        ],
                    );

                    $blockedId = $blocked->id;
                }

                FraudWatchlistIdentity::query()->updateOrCreate(
                    [
                        'fraud_watchlist_entry_id' => $entry->id,
                        'type' => $identity['type'],
                        'value_hash' => $identity['hash'],
                    ],
                    [
                        'label' => $identity['label'],
                        'blocked_identity_id' => $blockedId,
                    ],
                );
            }

            $entry->update(['metadata' => ['identity_count' => count($identities)]]);

            $this->verification->suspend($beneficiary, $admin, 'Confirmed fraud: '.$reason);
            $this->holdOutstanding($beneficiary, $admin, $reason);

            ComplianceAuditLog::query()->create([
                'administrator_id' => $admin->id,
                'beneficiary_id' => $beneficiary->id,
                'action' => 'fraud_watchlist.confirmed',
                'new_state' => [
                    'entry_id' => $entry->id,
                    'identity_count' => count($identities),
                    'status' => 'active',
                ],
                'reason' => $reason,
                'ip_address' => request()->ip(),
            ]);

            return $entry->refresh();
        });
    }

    public function clear(FraudWatchlistEntry $entry, AdminUser $admin, string $reason): void
    {
        DB::transaction(function () use ($entry, $admin, $reason): void {
            $entry->update([
                'status' => 'cleared',
                'cleared_at' => now(),
                'clear_reason' => $reason,
            ]);

            ComplianceAuditLog::query()->create([
                'administrator_id' => $admin->id,
                'beneficiary_id' => $entry->beneficiary_id,
                'action' => 'fraud_watchlist.cleared',
                'new_state' => ['entry_id' => $entry->id, 'status' => 'cleared'],
                'reason' => $reason,
                'ip_address' => request()->ip(),
            ]);
        });
    }

    /**
     * @return array{score: int, blocked: bool, reasons: array<int, string>, matches: array<int, FraudWatchlistIdentity>}
     */
    public function matchOrder(PaymentOrder $order): array
    {
        $hashes = $this->orderHashes($order);

        if ($hashes === []) {
            return ['score' => 0, 'blocked' => false, 'reasons' => [], 'matches' => []];
        }

        $matches = FraudWatchlistIdentity::query()
            ->with('entry')
            ->whereHas('entry', fn ($query) => $query->where('status', 'active'))
            ->where(function ($query) use ($hashes): void {
                foreach ($hashes as [$type, $hash]) {
                    $query->orWhere(function ($query) use ($type, $hash): void {
                        $query->where('type', $type)->where('value_hash', $hash);
                    });
                }
            })
            ->get();

        $score = 0;
        $blocked = false;
        $reasons = [];

        foreach ($matches as $match) {
            $weight = $match->type === 'name' ? 60 : 100;
            $score = max($score, $weight);

            if ($match->type !== 'name') {
                $blocked = true;
            }

            $reasons[] = 'Confirmed-fraud watchlist match ('.str_replace('_', ' ', $match->type).').';
        }

        return [
            'score' => $score,
            'blocked' => $blocked,
            'reasons' => array_values(array_unique($reasons)),
            'matches' => $matches->all(),
        ];
    }

    /**
     * @return array<int, array{type: string, hash: string, label: ?string, block: bool}>
     */
    private function identities(Beneficiary $beneficiary): array
    {
        $items = [];

        $add = function (string $type, ?string $hash, ?string $label = null, bool $block = true) use (&$items): void {
            if (blank($hash)) {
                return;
            }

            $key = $type.'|'.$hash;

            if (isset($items[$key])) {
                return;
            }

            $items[$key] = [
                'type' => $type,
                'hash' => $hash,
                'label' => $label !== null ? mb_substr($label, 0, 190) : null,
                'block' => $block,
            ];
        };

        $add('email', $beneficiary->email_hash, null, true);
        $add('phone', $beneficiary->phone_hash, null, true);
        $add('bank_account', $beneficiary->account_number_hash, $beneficiary->maskedAccountNumber(), true);
        $add('name', $this->nameHash($beneficiary->full_name ?: $beneficiary->account_name), null, false);

        $links = IdentityLink::query()
            ->where('subject_type', Beneficiary::class)
            ->where('subject_id', $beneficiary->id)
            ->get();

        foreach ($links as $link) {
            if ($link->link_type === 'ip') {
                continue;
            }

            $add(
                (string) $link->link_type,
                (string) $link->link_hash,
                $link->label,
                $link->link_type !== 'name',
            );
        }

        foreach ($beneficiary->orders()->get(['device_hash', 'metadata']) as $order) {
            $add('device', $order->device_hash, null, true);

            $ip = (string) (($order->metadata['ip'] ?? '') ?: '');

            if ($ip !== '' && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false) {
                $add('ip', hash('sha256', $ip), null, true);
            }
        }

        return array_values($items);
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function orderHashes(PaymentOrder $order): array
    {
        $beneficiary = $order->beneficiary;
        $metadata = (array) ($order->metadata ?? []);
        $hashes = [];

        $add = function (string $type, ?string $hash) use (&$hashes): void {
            if (! blank($hash)) {
                $hashes[] = [$type, $hash];
            }
        };

        $add('email', $order->creator_email_hash);
        $add('phone', $beneficiary?->phone_hash);
        $add('device', $order->device_hash);
        $add('bank_account', $beneficiary?->account_number_hash);
        $add('name', $this->nameHash((string) ($beneficiary?->full_name ?: $beneficiary?->account_name ?: $order->creator_name)));

        if (filled($metadata['ip'] ?? null)) {
            $add('ip', hash('sha256', (string) $metadata['ip']));
        }

        return $hashes;
    }

    private function holdOutstanding(Beneficiary $beneficiary, AdminUser $admin, string $reason): void
    {
        $orders = $beneficiary->orders()
            ->whereNotNull('paid_at')
            ->whereNotIn('status', [
                OrderStatus::Settled->value,
                OrderStatus::Cancelled->value,
                OrderStatus::Expired->value,
            ])
            ->get();

        foreach ($orders as $order) {
            if ($order->settlement?->status === SettlementStatus::Paid) {
                continue;
            }

            $this->verification->placeHold(
                $order,
                'Confirmed fraud watchlist: '.$reason,
                $admin,
            );
        }
    }

    private function nameHash(?string $name): ?string
    {
        $normalized = preg_replace('/[^a-z0-9]/', '', Str::lower((string) $name)) ?: '';

        return $normalized !== '' ? hash('sha256', $normalized) : null;
    }
}
