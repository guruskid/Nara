<?php

namespace App\Services\Risk;

use App\Models\BlockedIdentity;
use App\Models\DisposableEmailDomain;
use App\Models\EmailDomainAddress;
use App\Models\EmailDomainAssessment;
use App\Models\EmailDomainProfile;
use App\Models\PaymentOrder;

final class EmailDomainIntelligenceService
{
    /**
     * @var array<int, string>|null
     */
    private static ?array $fileDomains = null;

    public function isDisposableEmail(?string $email): bool
    {
        $domain = $this->domainOf($email);

        return $domain !== null && $this->isDisposableDomain($domain);
    }

    public function isDisposableDomain(string $domain): bool
    {
        $domain = mb_strtolower(trim($domain));

        if ($domain === '') {
            return false;
        }

        $domains = (array) config('email_intelligence.disposable_domains', []);
        $activeDomains = [];
        $inactiveDomains = [];

        try {
            $rows = DisposableEmailDomain::query()->get(['domain', 'active']);
            $activeDomains = $rows->where('active', true)->pluck('domain')->all();
            $inactiveDomains = $rows->where('active', false)->pluck('domain')->all();
        } catch (\Throwable) {
            // The database list may not exist during installation or migrations.
        }

        if ($this->matchesDomainList($domain, $activeDomains)) {
            return true;
        }

        if ($this->matchesDomainList($domain, $inactiveDomains)) {
            return false;
        }

        if ($this->matchesDomainList($domain, $domains)) {
            return true;
        }

        foreach ((array) config('email_intelligence.suspicious_keywords', []) as $keyword) {
            $keyword = mb_strtolower(trim((string) $keyword));

            if ($keyword !== '' && str_contains($domain, $keyword)) {
                return true;
            }
        }

        return $this->matchesDomainList($domain, $this->fileDomains());
    }

    /**
     * @return array<int, string>
     */
    private function fileDomains(): array
    {
        if (self::$fileDomains !== null) {
            return self::$fileDomains;
        }

        $path = resource_path('data/disposable_email_domains.txt');

        if (! is_file($path)) {
            return self::$fileDomains = [];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
        $domains = [];

        foreach ($lines as $line) {
            $line = mb_strtolower(trim($line));

            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            $domains[] = $line;
        }

        return self::$fileDomains = $domains;
    }

    /**
     * @return array{score: int, reasons: array<int, string>, domain: ?string, signals: array<string, mixed>}
     */
    public function assessOrder(PaymentOrder $order): array
    {
        $email = $order->creatorEmail();
        $domain = $this->domainOf($email);

        if ($domain === null || $email === null) {
            return ['score' => 0, 'reasons' => [], 'domain' => null, 'signals' => []];
        }

        $email = mb_strtolower(trim($email));
        $emailHash = hash('sha256', $email);
        $localPart = (string) strstr($email, '@', true);
        $beneficiary = $order->beneficiary;

        $disposable = $this->isDisposableDomain($domain);
        $free = $this->matchesDomainList($domain, (array) config('email_intelligence.free_domains', []));
        $role = in_array($this->roleKey($localPart), (array) config('email_intelligence.role_accounts', []), true);

        $thresholds = (array) config('email_intelligence.thresholds', []);

        $profile = EmailDomainProfile::query()->firstOrCreate(
            ['domain' => $domain],
            ['first_seen_at' => now(), 'last_seen_at' => now()],
        );

        $isNewDomain = $profile->first_seen_at !== null
            && $profile->first_seen_at->greaterThanOrEqualTo(now()->subDays((int) ($thresholds['new_domain_days'] ?? 14)));

        $address = EmailDomainAddress::query()->firstOrCreate(
            ['domain' => $domain, 'email_hash' => $emailHash],
            [
                'beneficiary_id' => $beneficiary?->id,
                'first_seen_at' => now(),
                'last_seen_at' => now(),
            ],
        );

        $newAddress = $address->wasRecentlyCreated;

        $address->update([
            'beneficiary_id' => $beneficiary?->id ?? $address->beneficiary_id,
            'last_seen_at' => now(),
        ]);

        $profile->update([
            'order_count' => $profile->order_count + 1,
            'address_count' => $profile->address_count + ($newAddress ? 1 : 0),
            'beneficiary_count' => $profile->beneficiary_count + ($newAddress && $beneficiary !== null ? 1 : 0),
            'is_disposable' => $disposable,
            'is_free' => $free,
            'last_seen_at' => now(),
        ]);

        $sharedProfiles = $profile->beneficiary_count;
        $blockedEmail = $this->blocked('email', $emailHash);
        $blockedDomain = $this->blocked('email_domain', hash('sha256', $domain));
        $nameMismatch = $this->nameMismatch($localPart, (string) $order->creator_name, (int) ($thresholds['name_similarity'] ?? 60));

        $score = 0;
        $reasons = [];

        if ($blockedEmail) {
            $score = 100;
            $reasons[] = 'Email address is blocklisted.';
        }

        if ($blockedDomain) {
            $score = 100;
            $reasons[] = 'Email domain is blocklisted.';
        }

        if ($disposable) {
            $score = max($score, 60);
            $reasons[] = 'Disposable email domain.';
        }

        if ($role) {
            $score = max($score, 25);
            $reasons[] = 'Role-style email account.';
        }

        if ($isNewDomain) {
            $score = max($score, 15);
            $reasons[] = 'Email domain was first seen on NARA recently.';
        }

        if ($sharedProfiles >= (int) ($thresholds['shared_domain_profiles'] ?? 5)) {
            $score = max($score, 40);
            $reasons[] = 'Email domain is used by multiple beneficiary profiles.';
        }

        if ($nameMismatch) {
            $score = max($score, 20);
            $reasons[] = 'Email account does not resemble the creator name.';
        }

        if ($free) {
            $score = max($score, 5);
            $reasons[] = 'Free email provider.';
        }

        $score = max(0, min(100, $score));

        EmailDomainAssessment::query()->create([
            'payment_order_id' => $order->id,
            'beneficiary_id' => $beneficiary?->id,
            'email_hash' => $emailHash,
            'domain' => $domain,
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
            'domain' => $domain,
            'signals' => [
                'disposable' => $disposable,
                'free' => $free,
                'role' => $role,
                'new_domain' => $isNewDomain,
                'shared_profiles' => $sharedProfiles,
                'name_mismatch' => $nameMismatch,
                'blocked_email' => $blockedEmail,
                'blocked_domain' => $blockedDomain,
            ],
        ];
    }

    private function domainOf(?string $email): ?string
    {
        if ($email === null || trim($email) === '') {
            return null;
        }

        $parts = explode('@', mb_strtolower(trim($email)));

        if (count($parts) !== 2 || $parts[1] === '') {
            return null;
        }

        $domain = rtrim($parts[1], '.');

        if (! str_contains($domain, '.') || mb_strlen($domain) > 190) {
            return null;
        }

        return $domain;
    }

    /**
     * @param  array<int, string>  $domains
     */
    private function matchesDomainList(string $domain, array $domains): bool
    {
        foreach ($domains as $listed) {
            $listed = mb_strtolower(trim((string) $listed));

            if ($listed !== '' && ($domain === $listed || str_ends_with($domain, '.'.$listed))) {
                return true;
            }
        }

        return false;
    }

    private function roleKey(string $localPart): string
    {
        $localPart = mb_strtolower(trim($localPart));
        $localPart = explode('+', $localPart)[0] ?? $localPart;

        return preg_replace('/[^a-z0-9-]/', '', $localPart) ?: '';
    }

    private function nameMismatch(string $localPart, string $creatorName, int $threshold): bool
    {
        $local = preg_replace('/[^a-z0-9]/', '', mb_strtolower($localPart)) ?: '';

        if ($local === '') {
            return true;
        }

        $tokens = preg_split('/[^a-z0-9]+/', mb_strtolower($creatorName)) ?: [];
        $tokens = array_values(array_filter($tokens, fn (string $token): bool => mb_strlen($token) >= 3));

        if ($tokens === []) {
            return false;
        }

        similar_text($local, implode('', $tokens), $percent);

        if ($percent >= $threshold) {
            return false;
        }

        foreach ($tokens as $token) {
            if (str_contains($local, $token) || str_contains($token, $local)) {
                return false;
            }
        }

        return true;
    }

    private function blocked(string $type, string $hash): bool
    {
        return BlockedIdentity::query()
            ->where('type', $type)
            ->where('value_hash', $hash)
            ->where('active', true)
            ->where(function ($query): void {
                $query->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->exists();
    }
}
