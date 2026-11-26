<?php

namespace App\Services\Payments\Exceptions;

use RuntimeException;

class PaymentProviderException extends RuntimeException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message,
        public readonly array $context = [],
        public readonly ?int $providerStatusCode = null,
    ) {
        parent::__construct($message);
    }
}
