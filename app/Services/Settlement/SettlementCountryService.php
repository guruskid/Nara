<?php

namespace App\Services\Settlement;

use Illuminate\Http\Request;
use Locale;

final class SettlementCountryService
{
    public function detect(Request $request): string
    {
        foreach (['CF-IPCountry', 'X-Vercel-IP-Country', 'X-Geo-Country', 'X-Country-Code'] as $header) {
            $code = strtoupper(trim((string) $request->header($header, '')));

            if (preg_match('/^[A-Z]{2}$/', $code) === 1 && ! in_array($code, ['XX', 'T1'], true)) {
                return $code;
            }
        }

        return strtoupper((string) config('settlement.default_country', 'NG'));
    }

    /**
     * @return array{code: string, name: string, currency: ?string, enabled: bool}
     */
    public function for(string $code): array
    {
        $code = strtoupper(trim($code));
        $config = (array) config('settlement.countries.'.$code, []);

        return [
            'code' => $code,
            'name' => (string) ($config['name'] ?? $this->countryName($code)),
            'currency' => isset($config['currency']) ? (string) $config['currency'] : null,
            'enabled' => (bool) ($config['enabled'] ?? false),
        ];
    }

    private function countryName(string $code): string
    {
        if (preg_match('/^[A-Z]{2}$/', $code) !== 1) {
            return 'your country';
        }

        if (! class_exists(Locale::class)) {
            return 'your country';
        }

        $name = Locale::getDisplayRegion('-'.$code, 'en');

        return $name !== '' && $name !== '-'.$code ? $name : 'your country';
    }
}
