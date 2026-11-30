<?php

namespace App\Services\Compliance\Identity\Providers;

use App\Models\Beneficiary;
use App\Services\Compliance\Identity\Contracts\IdentityProviderInterface;
use App\Services\Compliance\Identity\DTO\IdentityVerificationResult;
use Illuminate\Support\Facades\Http;

class HttpIdentityProvider implements IdentityProviderInterface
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

    public function verify(string $type, Beneficiary $beneficiary, array $payload = []): IdentityVerificationResult
    {
        if ($this->endpoint === '') {
            return new IdentityVerificationResult('pending', null, [], 'No identity provider is configured.');
        }

        try {
            $response = Http::withToken($this->apiKey)->timeout($this->timeout)->post($this->endpoint, [
                'type' => $type,
                'beneficiary_id' => $beneficiary->id,
                'payload' => $payload,
            ]);

            if (! $response->successful()) {
                return new IdentityVerificationResult('pending', null, [], 'Provider HTTP '.$response->status());
            }

            $data = (array) $response->json();
            $status = strtolower((string) ($data['status'] ?? 'pending'));
            $status = in_array($status, ['verified', 'approved', 'clear'], true)
                ? 'verified'
                : (in_array($status, ['rejected', 'declined', 'failed'], true) ? 'rejected' : 'pending');

            return new IdentityVerificationResult(
                status: $status,
                providerReference: isset($data['reference']) ? (string) $data['reference'] : null,
                checks: (array) ($data['checks'] ?? []),
                message: isset($data['message']) ? (string) $data['message'] : null,
                raw: $data,
            );
        } catch (\Throwable $exception) {
            return new IdentityVerificationResult('pending', null, [], $exception->getMessage());
        }
    }
}
