<?php

namespace App\Services\Payments\DTO;

use App\Enums\Currency;

final class ProviderWebhookEvent
{
    public const COLLECTION_SUCCESSFUL = 'collection.successful';

    public const COLLECTION_FAILED = 'collection.failed';

    public const PAYOUT_SUCCESSFUL = 'payout.successful';

    public const PAYOUT_FAILED = 'payout.failed';

    public const PAYOUT_REVERSED = 'payout.reversed';

    public const REFUND_SUCCESSFUL = 'refund.successful';

    public const REFUND_FAILED = 'refund.failed';

    public const UNKNOWN = 'unknown';

    /**
     * @param array<string, mixed> $raw
     */
    public function __construct(
        public readonly string $type,
        public readonly string $orderReference,
        public readonly ?string $providerTransactionId = null,
        public readonly ?int $amountMinor = null,
        public readonly ?Currency $currency = null,
        public readonly ?string $providerReference = null,
        public readonly ?string $paidAt = null,
        public readonly ?string $reason = null,
        public readonly array $raw = [],
    ) {}
}
