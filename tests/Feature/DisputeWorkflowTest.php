<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\Dispute;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class DisputeWorkflowTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Storage::fake('local');
    }

    public function test_admin_can_open_a_dispute_and_hold_settlement(): void
    {
        $order = $this->createNaraOrder(amount: '100000')->order;
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.disputes.store'), [
                'payment_order_id' => $order->id,
                'amount' => '1000',
                'reason' => 'Customer fraud claim',
                'description' => 'Payer disputes the transfer.',
            ])
            ->assertRedirect();

        $dispute = Dispute::query()->firstOrFail();

        $this->assertSame('open', $dispute->status);
        $this->assertSame('active', $order->refresh()->activeSettlementHold()?->hold_status);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.disputes.evidence.store', $dispute), [
                'evidence' => UploadedFile::fake()->create('proof.pdf', 100, 'application/pdf'),
            ])
            ->assertRedirect();

        $this->assertDatabaseCount('dispute_evidence', 1);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.disputes.status', $dispute), [
                'status' => 'won',
                'resolution_notes' => 'Evidence accepted by provider.',
            ])
            ->assertRedirect();

        $this->assertSame('won', $dispute->refresh()->status);
        $this->assertSame('released', $order->refresh()->activeSettlementHold()?->hold_status ?? 'released');
    }

    public function test_dispute_pages_render(): void
    {
        $order = $this->createNaraOrder()->order;
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.disputes.index'))
            ->assertOk()
            ->assertSee('Chargebacks');

        $dispute = Dispute::query()->create([
            'payment_order_id' => $order->id,
            'amount_minor' => 1000,
            'currency' => 'NGN',
            'reason' => 'Test',
            'status' => 'open',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.disputes.show', $dispute))
            ->assertOk()
            ->assertSee('Dispute details');
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
