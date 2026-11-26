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
            $this->settingSlug('collection_provider_'.$currency->value),
            $this->settingSlug('collection_provider'),
        );
    }

    public function forPayout(Currency $currency): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::Payout,
            $this->settingSlug('payout_provider_'.$currency->value),
            $this->settingSlug('payout_provider'),
        );
    }

    public function forBankVerification(): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::BankVerification,
            $this->settingSlug('verification_provider'),
        );
    }

    public function forConversion(): PaymentProviderInterface
    {
        return $this->forCapability(
            ProviderCapability::Conversion,
            $this->settingSlug('conversion_provider'),
        );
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

    private function forCapability(ProviderCapability $capability, ?string ...$preferred): PaymentProviderInterface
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

                if ($driver->capabilities()->supports($capability)) {
                    return $driver;
                }

                $errors[] = "{$slug} does not support {$capability->label()}.";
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
     * @param array<string, mixed> $definition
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
            'priority' => 0,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function defaultCapabilities(string $slug): array
    {
        return match ($slug) {
            'sandbox' => [
                'ngn_virtual_account', 'usd_virtual_account', 'bank_verification', 'payout',
                'conversion', 'refund', 'expire_virtual_account', 'exact_amount', 'custom_expiry',
            ],
            'monnify' => ['ngn_virtual_account', 'bank_verification', 'payout'],
            'flutterwave' => ['ngn_virtual_account', 'bank_verification', 'payout', 'refund', 'exact_amount'],
            'fincra' => ['bank_verification', 'payout', 'conversion'],
            default => [],
        };
    }
}
