<?php

namespace App\Services\Risk;

use App\Models\Beneficiary;
use App\Models\IdentityLink;
use App\Models\PaymentOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

final class IdentityGraphService
{
    public function recordBeneficiary(Beneficiary $beneficiary, ?PaymentOrder $order = null): void
    {
        $links = [
            'email' => [$beneficiary->email_hash, $beneficiary->email()],
            'phone' => [$beneficiary->phone_hash, $beneficiary->phone()],
            'bank_account' => [$beneficiary->account_number_hash, $beneficiary->maskedAccountNumber()],
            'name' => [$this->nameHash($beneficiary->full_name ?: $beneficiary->account_name), $beneficiary->full_name ?: $beneficiary->account_name],
        ];

        if ($order !== null) {
            $links['device'] = [$order->device_hash, null];
            $links['ip'] = [($order->metadata['ip'] ?? null) ? hash('sha256', (string) $order->metadata['ip']) : null, null];
        }

        foreach ($links as $type => [$hash, $label]) {
            if (blank($hash)) {
                continue;
            }

            IdentityLink::query()->updateOrCreate(
                [
                    'subject_type' => Beneficiary::class,
                    'subject_id' => $beneficiary->id,
                    'link_type' => $type,
                    'link_hash' => $hash,
                ],
                [
                    'label' => $label,
                    'first_seen_at' => now(),
                    'last_seen_at' => now(),
                    'metadata' => ['beneficiary_uuid' => $beneficiary->beneficiary_uuid],
                ],
            );
        }
    }

    /**
     * @return array{score: int, reasons: array<int, string>, links: array<string, int>}
     */
    public function assess(Beneficiary $beneficiary, ?PaymentOrder $order = null): array
    {
        $this->recordBeneficiary($beneficiary, $order);

        $links = IdentityLink::query()
            ->where('subject_type', Beneficiary::class)
            ->where('subject_id', $beneficiary->id)
            ->get()
            ->groupBy('link_type');

        $score = 0;
        $reasons = [];
        $counts = [];

        foreach ($links as $type => $group) {
            foreach ($group as $link) {
                $count = IdentityLink::query()
                    ->where('link_type', $type)
                    ->where('link_hash', $link->link_hash)
                    ->where('subject_type', Beneficiary::class)
                    ->where('subject_id', '!=', $beneficiary->id)
                    ->distinct()
                    ->count('subject_id');

                $counts[$type] = max($counts[$type] ?? 0, $count);

                $threshold = match ($type) {
                    'device' => (int) config('network.thresholds.shared_device_accounts', 3),
                    'ip' => (int) config('network.thresholds.shared_ip_accounts', 3),
                    'bank_account' => (int) config('network.thresholds.shared_bank_accounts', 2),
                    'email' => (int) config('network.thresholds.shared_email_accounts', 3),
                    'phone' => (int) config('network.thresholds.shared_phone_accounts', 3),
                    default => 99,
                };

                if (($count + 1) >= $threshold) {
                    $score = max($score, $type === 'bank_account' ? 75 : 55);
                    $reasons[] = ucfirst(str_replace('_', ' ', $type)).' is linked to '.$count.' other beneficiary account(s).';
                }
            }
        }

        $linkedIds = IdentityLink::query()
            ->where('subject_type', Beneficiary::class)
            ->whereIn('link_type', array_keys($links->all()))
            ->whereIn('link_hash', $links->flatMap(fn ($group) => $group->pluck('link_hash'))->all())
            ->where('subject_id', '!=', $beneficiary->id)
            ->pluck('subject_id')
            ->unique();

        $blockedLinks = Beneficiary::query()
            ->whereIn('id', $linkedIds)
            ->where(function ($query): void {
                $query->where('status', 'suspended')->orWhere('kyc_status', 'rejected');
            })
            ->count();

        if ($blockedLinks > 0) {
            $score = max($score, 95);
            $reasons[] = 'Identity is linked to a suspended or rejected beneficiary.';
        }

        $recentLinks = IdentityLink::query()
            ->where('subject_type', Beneficiary::class)
            ->whereIn('link_hash', $links->flatMap(fn ($group) => $group->pluck('link_hash'))->all())
            ->where('subject_id', '!=', $beneficiary->id)
            ->where('created_at', '>=', now()->subDay())
            ->distinct()
            ->count('subject_id');

        if ($recentLinks >= (int) config('network.thresholds.new_accounts_24h', 3)) {
            $score = max($score, 65);
            $reasons[] = 'Multiple new beneficiary accounts were linked in the last 24 hours.';
        }

        $similarNames = $this->similarNames($beneficiary->full_name ?: $beneficiary->account_name, $beneficiary->id);

        if ($similarNames > 0) {
            $score = max($score, 45);
            $reasons[] = 'Similar beneficiary names exist on other profiles.';
        }

        return ['score' => $score, 'reasons' => array_values(array_unique($reasons)), 'links' => $counts];
    }

    /**
     * @return array<string, mixed>
     */
    public function search(string $query): array
    {
        $query = trim($query);
        $hashes = [];

        if (filter_var($query, FILTER_VALIDATE_EMAIL)) {
            $hashes[] = ['email', hash('sha256', mb_strtolower($query))];
        }

        $digits = preg_replace('/\D+/', '', $query) ?: '';

        if (strlen($digits) === 10) {
            $hashes[] = ['bank_account', hash('sha256', $digits)];
            $hashes[] = ['phone', hash('sha256', $digits)];
        }

        if (preg_match('/^[a-f0-9]{64}$/', mb_strtolower($query)) === 1) {
            $hashes[] = ['device', mb_strtolower($query)];
        }

        if (filter_var($query, FILTER_VALIDATE_IP)) {
            $hashes[] = ['ip', hash('sha256', $query)];
        }

        $links = IdentityLink::query()
            ->where(function ($builder) use ($hashes, $query): void {
                foreach ($hashes as [$type, $hash]) {
                    $builder->orWhere(function ($builder) use ($type, $hash): void {
                        $builder->where('link_type', $type)->where('link_hash', $hash);
                    });
                }

                $builder->orWhere('label', 'like', '%'.$query.'%');
            })
            ->latest('last_seen_at')
            ->limit(200)
            ->get();

        $beneficiaryIds = $links->where('subject_type', Beneficiary::class)->pluck('subject_id')->unique();

        return [
            'links' => $links,
            'beneficiaries' => Beneficiary::query()->whereIn('id', $beneficiaryIds)->get(),
        ];
    }

    /**
     * @return array<string, Collection>
     */
    public function clusters(): array
    {
        return [
            'devices' => $this->topLinks('device'),
            'ips' => $this->topLinks('ip'),
            'bank_accounts' => $this->topLinks('bank_account'),
            'emails' => $this->topLinks('email'),
            'phones' => $this->topLinks('phone'),
            'names' => $this->topLinks('name'),
        ];
    }

    private function topLinks(string $type): Collection
    {
        return IdentityLink::query()
            ->select('link_hash')
            ->selectRaw('COUNT(DISTINCT subject_id) as accounts')
            ->where('link_type', $type)
            ->where('subject_type', Beneficiary::class)
            ->groupBy('link_hash')
            ->havingRaw('accounts > 1')
            ->orderByDesc('accounts')
            ->limit(25)
            ->get();
    }

    private function similarNames(string $name, int $excludeId): int
    {
        $normalized = $this->normalizeName($name);

        if (strlen($normalized) < 5) {
            return 0;
        }

        $threshold = (int) config('network.thresholds.name_similarity', 90);

        return Beneficiary::query()
            ->whereKeyNot($excludeId)
            ->where('status', 'active')
            ->limit(500)
            ->get()
            ->filter(function (Beneficiary $other) use ($normalized, $threshold): bool {
                $candidate = $this->normalizeName($other->full_name ?: $other->account_name);
                similar_text($normalized, $candidate, $percent);

                return $percent >= $threshold;
            })
            ->count();
    }

    private function nameHash(?string $name): ?string
    {
        $normalized = $this->normalizeName((string) $name);

        return $normalized !== '' ? hash('sha256', $normalized) : null;
    }

    private function normalizeName(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', Str::lower($name)) ?: '';
    }
}
