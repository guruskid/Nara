<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Services\Risk\FraudRiskService;
use App\Services\Risk\IdentityGraphService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class IdentityGraphTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_shared_identity_links_raise_risk_and_render_admin_page(): void
    {
        config(['network.thresholds.shared_device_accounts' => 2]);

        $first = $this->createNaraOrder(accountNumber: '1010101010')->order;
        $second = $this->createNaraOrder(accountNumber: '2020202020')->order;

        $first->update(['device_hash' => hash('sha256', 'shared-device')]);
        $second->update(['device_hash' => hash('sha256', 'shared-device')]);
        app(IdentityGraphService::class)->recordBeneficiary($first->refresh()->beneficiary, $first);

        $assessment = app(IdentityGraphService::class)->assess($second->refresh()->beneficiary, $second);
        $this->assertGreaterThanOrEqual(50, $assessment['score']);
        $this->assertNotEmpty($assessment['reasons']);

        app(FraudRiskService::class)->assessOrder($second->refresh());

        $this->assertContains($second->refresh()->risk_status, ['review', 'hold']);

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.identity-graph', ['q' => $second->beneficiary->email()]))
            ->assertOk()
            ->assertSee('Identity links');
    }

    public function test_admin_can_run_identity_checks_for_a_beneficiary(): void
    {
        $order = $this->createNaraOrder()->order;
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.beneficiaries.identity-checks', $order->beneficiary), [
                'types' => ['nin', 'liveness'],
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('identity_verifications', 2);
        $this->assertDatabaseHas('identity_verifications', [
            'beneficiary_id' => $order->beneficiary_id,
            'verification_type' => 'nin',
            'status' => 'pending',
        ]);
    }
}
