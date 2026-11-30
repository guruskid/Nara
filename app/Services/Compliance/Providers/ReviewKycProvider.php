<?php

namespace App\Services\Compliance\Providers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryKycRecord;
use App\Services\Compliance\Contracts\KycProviderInterface;
use App\Services\Compliance\DTO\KycVerificationResult;

/**
 * Built-in staff review workflow. It never marks a beneficiary as verified;
 * an authorised administrator must approve or reject the submission.
 */
class ReviewKycProvider implements KycProviderInterface
{
    public function name(): string
    {
        return 'review';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function startVerification(Beneficiary $beneficiary, BeneficiaryKycRecord $record, array $payload = []): KycVerificationResult
    {
        return new KycVerificationResult(
            status: 'pending',
            providerReference: 'REVIEW-'.$record->id,
            message: 'Awaiting NARA compliance review.',
            raw: ['mode' => 'review'],
        );
    }

    public function checkStatus(string $reference): KycVerificationResult
    {
        return new KycVerificationResult('pending', $reference, 'Compliance review has not been completed.');
    }
}
