<?php

namespace App\Services\Payments\Exceptions;

class InvalidWebhookSignatureException extends PaymentProviderException
{
    public function __construct(string $provider, ?string $message = null)
    {
        parent::__construct($message ?? "Invalid webhook signature for {$provider}.", ['provider' => $provider]);
    }
}
