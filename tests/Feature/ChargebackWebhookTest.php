<?php

namespace Tests\Feature;

use App\Models\Dispute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class ChargebackWebhookTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        config(['chargebacks.providers.generic.secret' => 'chargeback-secret']);
    }

    public function test_provider_chargeback_opens_a_dispute_and_holds_settlement(): void
    {
        $order = $this->createNaraOrder(amount: '100000')->order;
        $payload = json_encode([
            'event_id' => 'cb_evt_1',
            'event' => 'chargeback.opened',
            'order_reference' => $order->public_reference,
            'provider_reference' => 'CB-REF-1',
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
            'reason' => 'Customer dispute',
            'due_at' => now()->addDays(3)->toIso8601String(),
        ], JSON_THROW_ON_ERROR);

        $this->sendChargeback($payload)->assertOk()->assertJsonPath('status', 'accepted');

        $dispute = Dispute::query()->firstOrFail();
        $this->assertSame('open', $dispute->status);
        $this->assertSame('CB-REF-1', $dispute->provider_reference);
        $this->assertSame('active', $order->refresh()->activeSettlementHold()?->hold_status);

        $this->sendChargeback($payload)->assertOk()->assertJsonPath('status', 'duplicate');
        $this->assertSame(1, Dispute::query()->count());
    }

    public function test_chargeback_won_event_releases_the_dispute_hold(): void
    {
        $order = $this->createNaraOrder(amount: '100000')->order;

        $this->sendChargeback(json_encode([
            'event_id' => 'cb_evt_2',
            'event' => 'chargeback.opened',
            'order_reference' => $order->public_reference,
            'provider_reference' => 'CB-REF-2',
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
            'reason' => 'Customer dispute',
        ], JSON_THROW_ON_ERROR))->assertOk();

        $this->sendChargeback(json_encode([
            'event_id' => 'cb_evt_3',
            'event' => 'chargeback.won',
            'order_reference' => $order->public_reference,
            'provider_reference' => 'CB-REF-2',
            'amount_minor' => 10_000_000,
            'currency' => 'NGN',
        ], JSON_THROW_ON_ERROR))->assertOk();

        $this->assertSame('won', Dispute::query()->firstOrFail()->status);
        $this->assertNull($order->refresh()->activeSettlementHold());
    }

    public function test_invalid_signature_is_rejected(): void
    {
        $payload = json_encode(['event_id' => 'bad', 'event' => 'chargeback.opened'], JSON_THROW_ON_ERROR);

        $this->call('POST', '/webhooks/chargebacks/generic', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHARGEBACK_SIGNATURE' => 'invalid',
        ], $payload)->assertStatus(400);
    }

    private function sendChargeback(string $payload)
    {
        return $this->call('POST', '/webhooks/chargebacks/generic', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CHARGEBACK_SIGNATURE' => hash_hmac('sha256', $payload, 'chargeback-secret'),
        ], $payload);
    }
}
