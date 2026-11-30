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
        $default = (int) config('compliance.beneficiary_kyc.thresholds_minor.default', 50000000);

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
