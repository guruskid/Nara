<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use App\Enums\SettlementStatus;
use App\Models\PaymentOrder;
use App\Models\Settlement;
use LogicException;

class InvalidStatusTransitionException extends LogicException
{
    public static function forOrder(PaymentOrder $order, OrderStatus $from, OrderStatus $to): self
    {
        return new self(sprintf(
            'Order %s cannot move from %s to %s.',
            $order->public_reference ?: '#'.$order->getKey(),
            $from->value,
            $to->value,
        ));
    }

    public static function forSettlement(Settlement $settlement, SettlementStatus $from, SettlementStatus $to): self
    {
        return new self(sprintf(
            'Settlement #%s cannot move from %s to %s.',
            $settlement->getKey(),
            $from->value,
            $to->value,
        ));
    }
}
