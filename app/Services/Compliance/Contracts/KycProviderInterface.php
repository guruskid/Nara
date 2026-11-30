<?php

namespace App\Services\Compliance\Contracts;

use App\Models\Beneficiary;
use App\Models\BeneficiaryKycRecord;
use App\Services\Compliance\DTO\KycVerificationResult;

interface KycProviderInterface
{
    public function name(): string;

    public function isConfigured(): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function startVerification(Beneficiary $beneficiary, BeneficiaryKycRecord $record, array $payload = []): KycVerificationResult;

    public function checkStatus(string $reference): KycVerificationResult;
}
