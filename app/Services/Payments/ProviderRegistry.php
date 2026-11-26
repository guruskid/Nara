<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Models\PaymentProvider;

final class ProviderRegistry
{
    /**
     * @return array<int, PaymentProvider>
     */
    public function sync(): array
    {
        $providers = [];

        foreach (config('payments.providers', []) as $slug => $definition) {
            $capabilities = $this->defaultCapabilities($slug);

            $providers[] = PaymentProvider::firstOrCreate(
                ['slug' => $slug],
                [
                    'name' => $definition['name'] ?? ucfirst($slug),
                    'driver' => $definition['driver'],
                    'enabled' => (bool) ($definition['enabled'] ?? false),
                    'mode' => str_contains((string) ($definition['base_url'] ?? ''), 'sandbox') ? 'sandbox' : 'live',
                    'capabilities' => $capabilities,
                    'supports_usd' => $slug === 'sandbox',
                    'collection_currencies' => $this->collectionCurrencies($slug),
                    'notes' => $slug === 'fincra'
                        ? 'Fincra is used for bank resolution, NGN payouts and executable FX. Per-order virtual accounts are not issued by this adapter.'
                        : null,
                ],
            );
        }

        return $providers;
    }

    /**
     * @return array<int, string>
     */
    private function defaultCapabilities(string $slug): array
    {
        return match ($slug) {
            'sandbox' => [
                'ngn_virtual_account', 'usd_virtual_account', 'bank_verification', 'payout',
                'conversion', 'refund', 'expire_virtual_account', 'exact_amount', 'open_amount', 'custom_expiry',
            ],
            'monnify' => ['ngn_virtual_account', 'bank_verification', 'payout', 'open_amount'],
            'flutterwave' => ['ngn_virtual_account', 'bank_verification', 'payout', 'refund', 'exact_amount'],
            'fincra' => ['bank_verification', 'payout', 'conversion'],
            default => [],
        };
    }

    /**
     * @return array<int, string>
     */
    private function collectionCurrencies(string $slug): array
    {
        return match ($slug) {
            'sandbox' => array_map(fn (Currency $currency): string => $currency->value, Currency::collectionCurrencies()),
            'monnify' => ['NGN'],
            'flutterwave' => ['NGN'],
            default => [],
        };
    }
}
