<?php

namespace App\Services\Compliance\Providers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryKycRecord;
use App\Services\Compliance\Contracts\KycProviderInterface;
use App\Services\Compliance\DTO\KycVerificationResult;

class ManualKycProvider implements KycProviderInterface
{
    public function name(): string
    {
        return 'manual';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function startVerification(Beneficiary $beneficiary, BeneficiaryKycRecord $record, array $payload = []): KycVerificationResult
    {
        return new KycVerificationResult(
            status: 'pending',
            providerReference: 'MANUAL-'.$record->id,
            message: 'Awaiting authorized compliance officer review.',
            raw: ['mode' => 'manual'],
        );
    }

    public function checkStatus(string $reference): KycVerificationResult
    {
        return new KycVerificationResult('pending', $reference, 'Manual review has not been completed.');
    }
}
