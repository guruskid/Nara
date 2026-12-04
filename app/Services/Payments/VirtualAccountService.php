<?php

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Models\PaymentOrder;
use App\Models\VirtualAccount;
use App\Services\Payments\DTO\VirtualAccountRequest;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;

final class VirtualAccountService
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
    ) {}

    public function issue(PaymentOrder $order): VirtualAccount
    {
        $provider = $this->providers->forCollection($order->collection_currency);

        if ($order->collection_currency->value === 'USD' && ! $provider->capabilities()->supports(ProviderCapability::UsdVirtualAccount)) {
            throw new UnsupportedCapabilityException($provider->name(), ProviderCapability::UsdVirtualAccount);
        }

        if ($order->isOpenAmount() && ! $provider->capabilities()->supports(ProviderCapability::OpenAmount)) {
            throw new UnsupportedCapabilityException($provider->name(), ProviderCapability::OpenAmount);
        }

        if ($order->collection_currency !== Currency::NGN && ! $provider->providerSupportsCurrency($order->collection_currency)) {
            throw new UnsupportedCapabilityException(
                $provider->name(),
                ProviderCapability::NgnVirtualAccount,
                $provider->name().' does not support '.$order->collection_currency->value.' collection accounts.',
            );
        }

        $result = $provider->createVirtualAccount(new VirtualAccountRequest(
            orderReference: $order->public_reference,
            currency: $order->collection_currency,
            expectedAmount: $order->requestedMoney(),
            customerName: $order->creator_name,
            customerEmail: $order->creatorEmail(),
            customerPhone: $order->creatorPhone(),
            expiresAt: $order->payment_expires_at,
            narration: 'NARA collection '.$order->public_reference,
            metadata: ['order_id' => $order->id],
        ));

        $accountNumberHash = hash('sha256', implode('|', [
            $provider->slug(),
            (string) $result->bankCode,
            $order->collection_currency->value,
            $result->accountNumber,
        ]));

        $fingerprint = VirtualAccount::fingerprintFor(
            $provider->slug(),
            $order->collection_currency->value,
            $result->accountNumber,
        );

        if (VirtualAccount::query()
            ->where('provider', $provider->slug())
            ->where(function ($query) use ($accountNumberHash, $fingerprint): void {
                $query->where('account_number_hash', $accountNumberHash)
                    ->orWhere('account_number_fingerprint', $fingerprint);
            })
            ->exists()) {
            throw new PaymentProviderException('The provider returned a virtual account that was already issued by NARA. Reissued numbers are permanently blocked to prevent payments reaching the wrong request.');
        }

        $providerReference = $result->providerReference;

        if (VirtualAccount::query()
            ->where('provider', $provider->slug())
            ->where('provider_reference', $providerReference)
            ->exists()) {
            $providerReference .= '-'.substr(bin2hex(random_bytes(4)), 0, 8);
        }

        $account = VirtualAccount::create([
            'payment_order_id' => $order->id,
            'provider' => $provider->slug(),
            'provider_reference' => $providerReference,
            'account_number_encrypted' => $result->accountNumber,
            'account_number_last4' => substr($result->accountNumber, -4),
            'account_number_hash' => $accountNumberHash,
            'account_number_fingerprint' => $fingerprint,
            'account_name' => $result->accountName,
            'bank_name' => $result->bankName,
            'bank_code' => $result->bankCode,
            'currency' => $order->collection_currency->value,
            'expected_amount_minor' => $order->collection_amount_minor,
            'status' => 'active',
            'expires_at' => $result->expiresAt ?? $order->payment_expires_at,
            'payment_instructions' => $result->instructions,
            'metadata' => ['provider_response' => $result->raw],
        ]);

        $order->update([
            'payment_provider' => $provider->slug(),
            'provider_reference' => $result->providerReference,
        ]);

        return $account;
    }
}
