<?php

namespace App\Services\Payments\Exceptions;

use App\Enums\ProviderCapability;

class UnsupportedCapabilityException extends PaymentProviderException
{
    public function __construct(
        public readonly string $providerName,
        public readonly ProviderCapability $capability,
        ?string $message = null,
    ) {
        parent::__construct(
            $message ?? sprintf(
                '%s does not support %s under the current configuration. No operation was performed.',
                $providerName,
                $capability->label(),
            ),
            ['capability' => $capability->value, 'provider' => $providerName],
        );
    }
}
