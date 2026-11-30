<?php

namespace App\Services\Compliance\Identity\Contracts;

use App\Models\Beneficiary;
use App\Services\Compliance\Identity\DTO\IdentityVerificationResult;

interface IdentityProviderInterface
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function verify(string $type, Beneficiary $beneficiary, array $payload = []): IdentityVerificationResult;
}
