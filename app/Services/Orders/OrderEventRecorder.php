<?php

namespace App\Services\Orders;

use App\Models\PaymentOrder;
use App\Models\PaymentOrderEvent;

final class OrderEventRecorder
{
    /**
     * @param array<string, mixed> $metadata
     */
    public function record(
        PaymentOrder $order,
        string $type,
        string $description,
        string $actorType = 'system',
        ?string $actorId = null,
        array $metadata = [],
    ): PaymentOrderEvent {
        return PaymentOrderEvent::create([
            'payment_order_id' => $order->id,
            'event_type' => $type,
            'description' => $description,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'metadata' => $metadata,
            'occurred_at' => now(),
        ]);
    }
}
