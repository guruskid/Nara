<?php

namespace App\Services\Payments\DTO;

use App\Enums\ProviderCapability;
use App\Models\PaymentProvider;

final class ProviderCapabilities
{
    /**
     * @param array<int, ProviderCapability> $capabilities
     */
    public function __construct(
        public readonly string $provider,
        public readonly array $capabilities,
        public readonly bool $sandbox = false,
    ) {}

    /**
     * @param array<int, string> $values
     */
    public static function fromArray(string $provider, array $values, bool $sandbox = false): self
    {
        $capabilities = [];

        foreach ($values as $value) {
            $capability = ProviderCapability::tryFrom($value);

            if ($capability !== null) {
                $capabilities[] = $capability;
            }
        }

        return new self($provider, $capabilities, $sandbox);
    }

    public static function fromModel(PaymentProvider $provider): self
    {
        return self::fromArray($provider->slug, $provider->capabilityList(), $provider->isSandbox());
    }

    public function supports(ProviderCapability $capability): bool
    {
        return in_array($capability, $this->capabilities, true);
    }

    /**
     * @return array<int, string>
     */
    public function values(): array
    {
        return array_map(fn (ProviderCapability $capability): string => $capability->value, $this->capabilities);
    }

    /**
     * @return array<string, bool>
     */
    public function toArray(): array
    {
        $result = [];

        foreach (ProviderCapability::cases() as $capability) {
            $result[$capability->value] = $this->supports($capability);
        }

        return $result;
    }
}
