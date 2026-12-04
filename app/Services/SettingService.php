<?php

namespace App\Services;

use App\Enums\Currency;
use App\Models\SystemSetting;
use Illuminate\Database\QueryException;

final class SettingService
{
    public function get(string $key, mixed $default = null): mixed
    {
        try {
            return SystemSetting::get($key, $default);
        } catch (QueryException) {
            return $default;
        }
    }

    public function bool(string $key, bool $default = false): bool
    {
        return filter_var($this->get($key, $default), FILTER_VALIDATE_BOOL);
    }

    public function int(string $key, int $default = 0): int
    {
        $value = $this->get($key, $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * @return array<int, mixed>
     */
    public function array(string $key, array $default = []): array
    {
        $value = $this->get($key, $default);

        return is_array($value) ? $value : $default;
    }

    /**
     * @return array<int, Currency>
     */
    public function collectionCurrencies(): array
    {
        $enabled = $this->array('enabled_collection_currencies', (array) config('nara.collection_currencies', ['NGN']));
        $currencies = [];

        foreach ($enabled as $currency) {
            $enum = Currency::tryFrom(strtoupper((string) $currency));

            if ($enum !== null && $this->isCurrencyEnabled($enum)) {
                $currencies[] = $enum;
            }
        }

        return $currencies;
    }

    public function isCurrencyEnabled(Currency $currency): bool
    {
        $enabled = array_map(
            fn (mixed $value): string => strtoupper((string) $value),
            $this->array('enabled_collection_currencies', (array) config('nara.collection_currencies', ['NGN'])),
        );

        if (! in_array($currency->value, $enabled, true)) {
            return false;
        }

        if ($currency === Currency::USD) {
            return $this->bool('usd_collections_enabled', (bool) env('NARA_USD_COLLECTIONS_ENABLED', false));
        }

        if ($currency->isAfrican() && $currency !== Currency::NGN) {
            return $this->bool('african_collections_enabled', (bool) env('NARA_AFRICAN_COLLECTIONS_ENABLED', true));
        }

        return true;
    }

    /**
     * @return array{min_minor: int, max_minor: int}
     */
    public function limits(Currency $currency): array
    {
        $defaults = (array) config(
            'nara.limits.'.$currency->value,
            (array) config('nara.limits.AFRICA', ['min_minor' => 100, 'max_minor' => 999999999]),
        );

        return [
            'min_minor' => $this->int(
                'min_amount_'.$currency->value.'_minor',
                $this->int('min_amount_AFRICA_minor', (int) ($defaults['min_minor'] ?? 100)),
            ),
            'max_minor' => $this->int(
                'max_amount_'.$currency->value.'_minor',
                $this->int('max_amount_AFRICA_minor', (int) ($defaults['max_minor'] ?? 999999999)),
            ),
        ];
    }

    public function settlementCurrencyFor(Currency $collectionCurrency): Currency
    {
        return Currency::NGN;
    }

    /**
     * Public announcement shown as a splash modal on the marketing site.
     *
     * The version is derived from the content, so editing the announcement
     * re-shows it to visitors who dismissed the previous one.
     *
     * @return array{enabled: bool, eyebrow: string, title: string, body: string, lines: array<int, string>, cta_label: string, cta_url: string, tone: string, version: string}
     */
    public function announcement(): array
    {
        $eyebrow = trim((string) $this->get('announcement_eyebrow', 'NARA update'));
        $title = trim((string) $this->get('announcement_title', ''));
        $body = trim((string) $this->get('announcement_body', ''));
        $ctaLabel = trim((string) $this->get('announcement_cta_label', ''));
        $ctaUrl = $this->safeAnnouncementUrl(trim((string) $this->get('announcement_cta_url', '')));
        $tone = (string) $this->get('announcement_tone', 'info');
        $tone = in_array($tone, ['info', 'success', 'warning', 'critical'], true) ? $tone : 'info';

        $lines = array_values(array_filter(
            array_map('trim', preg_split('/\R+/', $body) ?: []),
            fn (string $line): bool => $line !== '',
        ));

        return [
            'enabled' => $this->bool('announcement_enabled', false) && $title !== '',
            'eyebrow' => $eyebrow !== '' ? $eyebrow : 'NARA update',
            'title' => $title,
            'body' => $body,
            'lines' => $lines,
            'cta_label' => $ctaLabel,
            'cta_url' => $ctaUrl,
            'tone' => $tone,
            'version' => substr(hash('sha256', implode('|', [$eyebrow, $title, $body, $ctaLabel, $ctaUrl, $tone])), 0, 16),
        ];
    }

    /**
     * Allow only same-origin paths and absolute http(s) links, rejecting
     * javascript:, data: and protocol-relative URLs that could be abused.
     */
    private function safeAnnouncementUrl(string $url): string
    {
        if ($url === '') {
            return '';
        }

        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url) === 1 && filter_var($url, FILTER_VALIDATE_URL) !== false) {
            return $url;
        }

        return '';
    }

    /**
     * @return array<int, int>
     */
    public function expiryOptions(): array
    {
        $configured = $this->array('expiry_options_minutes', array_keys((array) config('nara.expiry_options', [])));
        $options = [];

        foreach ($configured as $minutes) {
            if (is_numeric($minutes) && (int) $minutes >= 5 && (int) $minutes <= 10080) {
                $options[] = (int) $minutes;
            }
        }

        sort($options);

        return $options !== [] ? $options : [15, 30, 60, 360, 1440];
    }

    public function defaultExpiryMinutes(): int
    {
        $default = (int) config('nara.default_expiry_minutes', 60);
        $minutes = $this->int('default_expiry_minutes', $default);

        return in_array($minutes, $this->expiryOptions(), true) ? $minutes : $this->expiryOptions()[0];
    }

    public function expiryGraceMinutes(): int
    {
        $default = max(1, (int) config('nara.expiry.archive_grace_minutes', 10080));

        $minutes = $this->int('expired_order_grace_minutes', $default);

        if ($minutes === $default && $this->get('expired_order_grace_days') !== null) {
            $minutes = $this->int('expired_order_grace_days', (int) config('nara.expiry.archive_grace_days', 7)) * 1440;
        }

        return max(1, min(525600, $minutes));
    }

    public function expiryGraceDays(): int
    {
        return max(1, (int) ceil($this->expiryGraceMinutes() / 1440));
    }

    /**
     * @return array<int, int>
     */
    public function keepAliveOptions(): array
    {
        $configured = $this->array('keep_alive_options_hours', (array) config('nara.expiry.keep_alive_hours', [24, 72, 168]));
        $options = [];

        foreach ($configured as $hours) {
            if (is_numeric($hours) && (int) $hours >= 1 && (int) $hours <= 720) {
                $options[] = (int) $hours;
            }
        }

        $options = array_values(array_unique($options));
        sort($options);

        return $options !== [] ? $options : [24, 72, 168];
    }

    public function maxExtensionDays(): int
    {
        $default = max(1, (int) config('nara.expiry.max_extension_days', 30));

        return min(365, max(1, $this->int('max_extension_days', $default)));
    }

    public function maxExtensions(): int
    {
        $default = max(1, (int) config('nara.expiry.max_extensions', 4));

        return min(20, max(1, $this->int('max_extensions', $default)));
    }

    public function maintenanceMode(): bool
    {
        return $this->bool('maintenance_mode', false);
    }

    public function usdCollectionsEnabled(): bool
    {
        return $this->isCurrencyEnabled(Currency::USD);
    }

    public function beneficiaryKycThreshold(Currency $currency): int
    {
        $default = (int) config('compliance.beneficiary_kyc.thresholds_minor.default', 5000000);

        return $this->int(
            'beneficiary_kyc_threshold_'.$currency->value.'_minor',
            $this->int('beneficiary_kyc_threshold_NGN_minor', $default),
        );
    }

    public function beneficiaryKycMandatory(): bool
    {
        return $this->bool('beneficiary_kyc_mandatory', (bool) config('compliance.beneficiary_kyc.mandatory', false));
    }

    public function settlementAutoReleaseEnabled(): bool
    {
        return $this->bool('settlement_auto_release_enabled', (bool) config('compliance.beneficiary_kyc.auto_release', true));
    }

    public function brandName(): string
    {
        return (string) config('nara.brand.name', 'NARA');
    }

    public function supportEmail(): string
    {
        return (string) $this->get('support_email', config('nara.brand.support_email', 'support@usenara.ng'));
    }

    public function supportPhone(): string
    {
        return (string) $this->get('support_phone', config('nara.brand.support_phone', ''));
    }

    public function expiryLabel(int $minutes): string
    {
        $labels = (array) config('nara.expiry_options', []);

        return $labels[$minutes] ?? match (true) {
            $minutes < 60 => $minutes.' minutes',
            $minutes === 60 => '1 hour',
            $minutes < 1440 => intdiv($minutes, 60).' hours',
            default => intdiv($minutes, 1440).' day(s)',
        };
    }
}
