<?php

namespace App\Services\Compliance\Chargebacks\Contracts;

use App\Services\Compliance\Chargebacks\DTO\ChargebackEvent;
use Illuminate\Http\Request;

interface ChargebackProviderInterface
{
    public function slug(): string;

    public function isConfigured(): bool;

    public function verifyWebhook(Request $request): bool;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function parseWebhook(array $payload, string $rawBody): ChargebackEvent;
}
