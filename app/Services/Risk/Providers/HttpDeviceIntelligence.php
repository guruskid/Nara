<?php

namespace App\Services\Risk\Providers;

use App\Services\Risk\Contracts\DeviceIntelligenceInterface;
use App\Services\Risk\DTO\DeviceAssessment;
use Illuminate\Support\Facades\Http;

class HttpDeviceIntelligence implements DeviceIntelligenceInterface
{
    public function __construct(
        private readonly string $endpoint,
        private readonly string $apiKey,
        private readonly int $timeout = 10,
    ) {}

    public function name(): string
    {
        return 'http';
    }

    public function assess(array $signals): DeviceAssessment
    {
        if ($this->endpoint === '') {
            return new DeviceAssessment(0, [], ['message' => 'No device intelligence provider configured.']);
        }

        try {
            $response = Http::withToken($this->apiKey)->timeout($this->timeout)->post($this->endpoint, $signals);

            if (! $response->successful()) {
                return new DeviceAssessment(0, [], ['message' => 'Provider HTTP '.$response->status()]);
            }

            $data = (array) $response->json();

            return new DeviceAssessment(
                score: max(0, min(100, (int) ($data['score'] ?? 0))),
                reasons: array_values(array_filter((array) ($data['reasons'] ?? []))),
                raw: $data,
            );
        } catch (\Throwable $exception) {
            return new DeviceAssessment(0, [], ['message' => $exception->getMessage()]);
        }
    }
}
