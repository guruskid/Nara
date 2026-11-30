<?php

namespace App\Services\Risk\Providers;

use App\Services\Risk\Contracts\BehaviouralIntelligenceInterface;
use App\Services\Risk\DTO\BehaviouralSignal;
use Illuminate\Support\Facades\Http;

class HttpBehaviouralIntelligence implements BehaviouralIntelligenceInterface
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

    public function assess(array $signals): BehaviouralSignal
    {
        if ($this->endpoint === '') {
            return new BehaviouralSignal(0, [], ['message' => 'No behavioural intelligence provider configured.']);
        }

        try {
            $response = Http::withToken($this->apiKey)->timeout($this->timeout)->post($this->endpoint, $signals);

            if (! $response->successful()) {
                return new BehaviouralSignal(0, [], ['message' => 'Provider HTTP '.$response->status()]);
            }

            $data = (array) $response->json();

            return new BehaviouralSignal(
                score: max(0, min(100, (int) ($data['score'] ?? 0))),
                reasons: array_values(array_filter((array) ($data['reasons'] ?? []))),
                raw: $data,
            );
        } catch (\Throwable $exception) {
            return new BehaviouralSignal(0, [], ['message' => $exception->getMessage()]);
        }
    }
}
