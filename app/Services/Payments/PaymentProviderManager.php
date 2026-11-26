<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Models\PaymentProvider;
use App\Models\SystemSetting;
use App\Services\Payments\Contracts\PaymentProviderInterface;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;

final class PaymentProviderManager
{
    /** @var array<string, PaymentProviderInterface> */
    private array $resolved = [];

    public function activeSlug(): string
    {
        try {
            $configured = SystemSetting::get('active_payment_provider');
        } catch (QueryException) {
            $configured = null;
        }

        return is_string($configured) && $configured !== ''
            ? $configured
            : (string) config('payments.default', config('nara.active_provider', 'sandbox'));
    }

    public function driver(?string $slug = null): PaymentProviderInterface
    {
        $slug = $slug ?: $this->activeSlug();

        if (isset($this->resolved[$slug])) {
            return $this->resolved[$slug];
        }

        $definition = config('payments.providers.'.$slug);

        if (! is_array($definition)) {
            throw new PaymentProviderException("Unknown payment provider [{$slug}].");
        }

        $model = $this->providerModel($slug, $definition);

        if (! $model->enabled) {
            throw new PaymentProviderException("Payment provider [{$slug}] is disabled.", ['provider' => $slug]);
        }

        /** @var class-string<PaymentProviderInterface> $driverClass */
        $driverClass = $definition['driver'];

        return $this->resolved[$slug] = new $driverClass($model, $definition);
    }

    public function forCollection(Currency $currency): PaymentProviderInterface
    {
        $capability = $currency === Currency::USD
            ? ProviderCapability::UsdVirtualAccount
            : ProviderCapability::NgnVirtualAccount;

        return $this->forCapability(
            $capability,
            $currency,
            $this->settingSlug('collection_provider_'.$currency->value),
            $this->settingSlug('collection_provider'),
        );
    }

    public function forPayout(Currency $currency): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::Payout,
            $currency,
            $this->settingSlug('payout_provider_'.$currency->value),
            $this->settingSlug('payout_provider'),
        );
    }

    public function forBankVerification(): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::BankVerification,
            null,
            $this->settingSlug('verification_provider'),
        );
    }

    public function forConversion(): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::Conversion,
            null,
            $this->settingSlug('conversion_provider'),
        );
    }

    public function providerSupportsCurrency(Currency $currency): bool
    {
        return $this->driver()->providerSupportsCurrency($currency);
    }

    public function supportsCollection(Currency $currency): bool
    {
        try {
            $this->forCollection($currency);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /**
     * @return array<int, Currency>
     */
    public function supportedCollectionCurrencies(): array
    {
        $supported = [];

        foreach ($this->enabled() as $provider) {
            $supported = array_merge($supported, $provider->supportedCollectionCurrencies());
        }

        return array_values(array_unique($supported, SORT_REGULAR));
    }

    /**
     * @return array<string, PaymentProviderInterface>
     */
    public function enabled(): array
    {
        $providers = [];

        foreach (array_keys(config('payments.providers', [])) as $slug) {
            try {
                $providers[$slug] = $this->driver($slug);
            } catch (PaymentProviderException $exception) {
                Log::debug('Skipping unavailable payment provider', [
                    'provider' => $slug,
                    'reason' => $exception->getMessage(),
                ]);
            }
        }

        return $providers;
    }

    /**
     * @return array<int, string>
     */
    public function availableFor(ProviderCapability $capability): array
    {
        $slugs = [];

        foreach ($this->enabled() as $slug => $provider) {
            if ($provider->capabilities()->supports($capability)) {
                $slugs[] = $slug;
            }
        }

        return $slugs;
    }

    private function forCapability(ProviderCapability $capability, ?Currency $currency = null, ?string ...$preferred): PaymentProviderInterface
    {
        $candidates = array_values(array_filter($preferred));

        if (! in_array($this->activeSlug(), $candidates, true)) {
            $candidates[] = $this->activeSlug();
        }

        foreach ($this->enabled() as $slug => $provider) {
            $candidates[] = $slug;
        }

        $errors = [];

        foreach (array_unique($candidates) as $slug) {
            try {
                $driver = $this->driver($slug);

                if ($driver->capabilities()->supports($capability) && ($currency === null || $driver->providerSupportsCurrency($currency))) {
                    return $driver;
                }

                $errors[] = "{$slug} does not support {$capability->label()}".($currency ? ' for '.$currency->value : '').'.';
            } catch (PaymentProviderException $exception) {
                $errors[] = $exception->getMessage();
            }
        }

        throw new UnsupportedCapabilityException(
            'configured providers',
            $capability,
            'No enabled payment provider supports '.$capability->label().'. '.implode(' ', array_slice($errors, 0, 3)),
        );
    }

    private function settingSlug(string $key): ?string
    {
        try {
            $value = SystemSetting::get($key);
        } catch (QueryException) {
            return null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $definition
     */
    private function providerModel(string $slug, array $definition): PaymentProvider
    {
        try {
            $model = PaymentProvider::query()->where('slug', $slug)->first();
        } catch (QueryException) {
            $model = null;
        }

        if ($model !== null) {
            return $model;
        }

        if (! ($definition['enabled'] ?? false)) {
            throw new PaymentProviderException("Payment provider [{$slug}] is not enabled.");
        }

        return new PaymentProvider([
            'name' => $definition['name'] ?? ucfirst($slug),
            'slug' => $slug,
            'driver' => $definition['driver'],
            'enabled' => true,
            'mode' => app()->environment('production') ? 'live' : 'sandbox',
            'capabilities' => $this->defaultCapabilities($slug),
            'supports_usd' => false,
            'collection_currencies' => $this->defaultCollectionCurrencies($slug),
            'priority' => 0,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function defaultCollectionCurrencies(string $slug): array
    {
        return match ($slug) {
            'sandbox' => array_map(fn (Currency $currency): string => $currency->value, Currency::collectionCurrencies()),
            'monnify', 'flutterwave' => ['NGN'],
            default => [],
        };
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
}
