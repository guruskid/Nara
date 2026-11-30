<?php

namespace App\Services\Compliance\Chargebacks;

use App\Enums\SettlementStatus;
use App\Models\ComplianceAuditLog;
use App\Models\Dispute;
use App\Models\PaymentOrder;
use App\Services\Admin\AdminAlertService;
use App\Services\Compliance\BeneficiaryVerificationService;
use App\Services\Compliance\Chargebacks\DTO\ChargebackEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

final class ChargebackService
{
    public function __construct(
        private readonly BeneficiaryVerificationService $verification,
        private readonly AdminAlertService $alerts,
    ) {}

    public function handle(ChargebackEvent $event): ?Dispute
    {
        $order = $this->findOrder($event);

        if ($order === null) {
            Log::warning('Chargeback event did not match an order', ['provider' => $event->provider, 'event_id' => $event->eventId]);

            return null;
        }

        $dispute = $this->findDispute($event, $order);

        if ($dispute === null) {
            $amountMinor = $event->amountMinor ?? (int) ($order->collection_amount_minor ?? 0);
            $currency = $event->currency ?? $order->collection_currency;

            $dispute = Dispute::query()->create([
                'payment_order_id' => $order->id,
                'provider' => $event->provider,
                'provider_reference' => $event->providerReference,
                'amount_minor' => $amountMinor,
                'currency' => $currency->value,
                'reason' => $event->reason ?: 'Provider chargeback',
                'description' => 'Chargeback opened by provider event '.$event->eventType.'.',
                'status' => 'open',
                'due_at' => $event->dueAt !== null ? Carbon::parse($event->dueAt) : null,
            ]);

            if ($order->settlement?->status !== SettlementStatus::Paid && $order->activeSettlementHold() === null) {
                $this->verification->placeHold($order, 'Dispute/chargeback review: '.($event->reason ?: 'provider chargeback'), null);
            }
        }

        $status = $this->mapStatus($event->eventType);

        $dispute->update([
            'provider' => $event->provider,
            'provider_reference' => $event->providerReference ?: $dispute->provider_reference,
            'status' => $status,
            'due_at' => $event->dueAt !== null ? Carbon::parse($event->dueAt) : $dispute->due_at,
            'resolved_at' => in_array($status, ['won', 'lost', 'accepted', 'rejected'], true) ? now() : $dispute->resolved_at,
            'resolution_notes' => trim((string) $dispute->resolution_notes.' Provider event: '.$event->eventType.'.'),
        ]);

        if (in_array($status, ['won', 'rejected'], true)) {
            $hold = $order->settlementHolds()
                ->where('hold_status', 'active')
                ->where('hold_reason', 'like', 'Dispute/chargeback review:%')
                ->latest('id')
                ->first();

            if ($hold !== null) {
                $this->verification->releaseHold($hold, null, 'Chargeback resolved in favour of the merchant.');
            }
        }

        ComplianceAuditLog::query()->create([
            'beneficiary_id' => $order->beneficiary_id,
            'payment_order_id' => $order->id,
            'action' => 'chargeback.provider_event',
            'new_state' => ['event' => $event->eventType, 'status' => $status],
            'reason' => $event->reason,
            'ip_address' => request()->ip(),
        ]);

        $this->alerts->send('Chargeback provider event', [
            'Provider: '.$event->provider,
            'Event: '.$event->eventType,
            'Order: '.$order->public_reference,
            'Dispute status: '.$status,
        ], ['super_admin', 'finance']);

        return $dispute;
    }

    private function findOrder(ChargebackEvent $event): ?PaymentOrder
    {
        if ($event->orderReference !== null) {
            $order = PaymentOrder::query()
                ->where('public_reference', $event->orderReference)
                ->orWhere('provider_reference', $event->orderReference)
                ->first();

            if ($order !== null) {
                return $order;
            }
        }

        if ($event->providerReference !== null) {
            return PaymentOrder::query()
                ->where('provider_reference', $event->providerReference)
                ->orWhereHas('collections', fn ($query) => $query->where('provider_transaction_id', $event->providerReference))
                ->first();
        }

        return null;
    }

    private function findDispute(ChargebackEvent $event, PaymentOrder $order): ?Dispute
    {
        return Dispute::query()
            ->where('payment_order_id', $order->id)
            ->when($event->providerReference !== null, fn ($query) => $query->where('provider_reference', $event->providerReference))
            ->latest('id')
            ->first();
    }

    private function mapStatus(string $eventType): string
    {
        return match (true) {
            str_contains($eventType, 'won'), str_contains($eventType, 'reversed') => 'won',
            str_contains($eventType, 'lost'), str_contains($eventType, 'accepted') => 'lost',
            str_contains($eventType, 'rejected') => 'rejected',
            str_contains($eventType, 'evidence'), str_contains($eventType, 'review') => 'under_review',
            default => 'open',
        };
    }
}
