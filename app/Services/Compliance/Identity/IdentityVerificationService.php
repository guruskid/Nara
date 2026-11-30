<?php

namespace App\Services\Compliance\Identity;

use App\Models\Beneficiary;
use App\Models\IdentityVerification;
use Illuminate\Support\Facades\Log;

final class IdentityVerificationService
{
    public function __construct(private readonly IdentityProviderManager $providers) {}

    /**
     * @param  array<int, string>  $types
     * @param  array<string, mixed>  $payload
     * @return array<int, IdentityVerification>
     */
    public function run(Beneficiary $beneficiary, array $types, array $payload = []): array
    {
        $records = [];

        foreach (array_unique($types) as $type) {
            $result = $this->providers->driver()->verify($type, $beneficiary, $payload);

            $records[] = IdentityVerification::query()->create([
                'beneficiary_id' => $beneficiary->id,
                'verification_type' => $type,
                'provider' => $this->providers->driver()->name(),
                'provider_reference' => $result->providerReference,
                'status' => $result->status,
                'result' => [
                    'checks' => $result->checks,
                    'message' => $result->message,
                ],
                'checked_at' => now(),
                'expires_at' => now()->addYear(),
            ]);

            Log::info('Identity verification checked', [
                'beneficiary_id' => $beneficiary->id,
                'type' => $type,
                'status' => $result->status,
            ]);
        }

        return $records;
    }
}
