<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BehaviouralAssessment;
use App\Models\DeviceProfile;
use App\Services\Risk\BehaviouralIntelligenceService;
use App\Services\Risk\FraudRiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class BehaviouralIntelligenceTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();

        config([
            'network.behavioural.thresholds.orders_24h' => 2,
            'network.behavioural.thresholds.distinct_beneficiaries' => 2,
            'network.behavioural.thresholds.shared_ip_devices' => 2,
            'network.behavioural.thresholds.new_device_minutes' => 10,
        ]);
    }

    public function test_a_device_creating_orders_for_multiple_beneficiaries_escalates_the_order(): void
    {
        $first = $this->createNaraOrder(accountNumber: '1111111111')->order;
        $second = $this->createNaraOrder(accountNumber: '2222222222')->order;

        $deviceHash = hash('sha256', 'shared-behavioural-device');
        $ip = '203.0.113.9';

        foreach ([$first, $second] as $order) {
            $order->update([
                'device_hash' => $deviceHash,
                'metadata' => array_merge((array) $order->metadata, ['ip' => $ip]),
            ]);
        }

        $assessment = app(BehaviouralIntelligenceService::class)->assessOrder($second->refresh());

        $this->assertGreaterThanOrEqual(70, $assessment['score']);
        $this->assertSame('local', $assessment['provider']);
        $this->assertSame(2, $assessment['signals']['distinct_beneficiaries']);
        $this->assertContains('One device is creating orders for multiple beneficiaries.', $assessment['reasons']);

        $stored = BehaviouralAssessment::query()->where('payment_order_id', $second->id)->latest('id')->firstOrFail();
        $this->assertSame('high', $stored->risk_level);

        app(FraudRiskService::class)->assessOrder($second->refresh());

        $this->assertSame('hold', $second->refresh()->risk_status);
        $this->assertTrue($second->requires_review);
    }

    public function test_device_profiles_record_first_and_last_seen_signals(): void
    {
        $order = $this->createNaraOrder()->order;
        $deviceHash = hash('sha256', 'profile-device');

        $order->update([
            'device_hash' => $deviceHash,
            'metadata' => array_merge((array) $order->metadata, ['ip' => '198.51.100.7', 'user_agent' => 'NARA Test Browser']),
        ]);

        app(BehaviouralIntelligenceService::class)->assessOrder($order->refresh());
        app(BehaviouralIntelligenceService::class)->assessOrder($order->refresh());

        $profile = DeviceProfile::query()->where('device_hash', $deviceHash)->firstOrFail();

        $this->assertSame(2, $profile->request_count);
        $this->assertSame(2, $profile->order_count);
        $this->assertNotNull($profile->first_seen_at);
        $this->assertNotNull($profile->last_seen_at);
        $this->assertSame(hash('sha256', '198.51.100.7'), $profile->ip_hash);
    }

    public function test_admin_device_intelligence_page_renders(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.device-intelligence'))
            ->assertOk()
            ->assertSee('Device and behaviour')
            ->assertSee('Known devices');
    }
}
