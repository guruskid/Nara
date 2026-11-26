<?php

namespace App\Models;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PaymentProvider extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'capabilities' => 'array',
            'supports_usd' => 'boolean',
            'collection_currencies' => 'array',
            'priority' => 'integer',
        ];
    }

    public function configurations(): HasMany
    {
        return $this->hasMany(ProviderConfiguration::class);
    }

    /**
     * @return array<int, string>
     */
    public function capabilityList(): array
    {
        return $this->capabilities ?? [];
    }

    public function supports(ProviderCapability $capability): bool
    {
        return in_array($capability->value, $this->capabilityList(), true);
    }

    public function supportsCollectionCurrency(Currency $currency): bool
    {
        $supported = $this->collection_currencies;

        if (! is_array($supported) || $supported === []) {
            return $currency === Currency::NGN;
        }

        return in_array($currency->value, $supported, true);
    }

    public function isSandbox(): bool
    {
        return $this->mode === 'sandbox';
    }
}
