<?php

namespace App\Services\Compliance\Identity\Providers;

use App\Models\Beneficiary;
use App\Services\Compliance\Identity\Contracts\IdentityProviderInterface;
use App\Services\Compliance\Identity\DTO\IdentityVerificationResult;

class ReviewIdentityProvider implements IdentityProviderInterface
{
    public function name(): string
    {
        return 'review';
    }

    public function verify(string $type, Beneficiary $beneficiary, array $payload = []): IdentityVerificationResult
    {
        return new IdentityVerificationResult(
            status: 'pending',
            providerReference: 'REVIEW-'.strtoupper($type).'-'.$beneficiary->id,
            checks: ['mode' => 'manual_review', 'type' => $type],
            message: 'Awaiting compliance review.',
        );
    }
}
