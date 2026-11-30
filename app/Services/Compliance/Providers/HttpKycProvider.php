<?php

namespace App\Services\Compliance\Providers;

use App\Models\Beneficiary;
use App\Models\BeneficiaryKycRecord;
use App\Services\Compliance\Contracts\KycProviderInterface;
use App\Services\Compliance\DTO\KycVerificationResult;
use Illuminate\Support\Facades\Http;

class HttpKycProvider implements KycProviderInterface
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $apiKey,
        private readonly int $timeout = 20,
    ) {}

    public function name(): string
    {
        return 'http';
    }

    public function isConfigured(): bool
    {
        return $this->endpoint !== '';
    }

    public function startVerification(Beneficiary $beneficiary, BeneficiaryKycRecord $record, array $payload = []): KycVerificationResult
    {
        if (! $this->isConfigured()) {
            return new KycVerificationResult('pending', null, 'No KYC provider is configured.');
        }

        $response = Http::withToken($this->apiKey)
            ->timeout($this->timeout)
            ->post($this->endpoint, $payload);

        if (! $response->successful()) {
            return new KycVerificationResult('error', null, 'KYC provider returned HTTP '.$response->status(), ['body' => mb_substr($response->body(), 0, 1000)]);
        }

        $data = (array) $response->json();
        $status = strtolower((string) ($data['status'] ?? 'pending'));

        if (in_array($status, ['verified', 'approved', 'clear'], true)) {
            $status = 'verified';
        } elseif (in_array($status, ['rejected', 'declined', 'failed'], true)) {
            $status = 'rejected';
        } else {
            $status = 'pending';
        }

        return new KycVerificationResult(
            status: $status,
            providerReference: isset($data['reference']) ? (string) $data['reference'] : null,
            message: isset($data['message']) ? (string) $data['message'] : null,
            raw: $data,
        );
    }

    public function checkStatus(string $reference): KycVerificationResult
    {
        if (! $this->isConfigured()) {
            return new KycVerificationResult('pending', $reference, 'No KYC provider is configured.');
        }

        $response = Http::withToken($this->apiKey)->timeout($this->timeout)->get($this->endpoint, ['reference' => $reference]);

        if (! $response->successful()) {
            return new KycVerificationResult('error', $reference, 'KYC provider returned HTTP '.$response->status());
        }

        $data = (array) $response->json();
        $status = strtolower((string) ($data['status'] ?? 'pending'));

        return new KycVerificationResult(
            status: in_array($status, ['verified', 'approved', 'clear'], true) ? 'verified' : (in_array($status, ['rejected', 'declined', 'failed'], true) ? 'rejected' : 'pending'),
            providerReference: $reference,
            message: isset($data['message']) ? (string) $data['message'] : null,
            raw: $data,
        );
    }
}
