<?php

namespace App\Services\Payments\Exceptions;

class ProviderTimeoutException extends PaymentProviderException
{
    public function __construct(string $provider, ?string $message = null)
    {
        parent::__construct($message ?? "{$provider} did not respond in time. The operation status is unknown.", ['provider' => $provider]);
    }
}
