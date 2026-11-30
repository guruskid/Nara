<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\ComplianceCase;
use App\Models\EvidenceExport;
use App\Models\LegalHold;
use App\Models\LegalRequest;
use App\Models\SarFiling;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class LegalAndFilingTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_legal_request_places_hold_and_exports_evidence_pack(): void
    {
        $order = $this->createNaraOrder()->order;
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.legal-requests.store'), [
                'agency' => 'EFCC',
                'agency_case_number' => 'EFCC/2026/001',
                'requester_name' => 'Investigator',
                'requester_email' => 'investigator@example.com',
                'request_type' => 'preservation',
                'legal_basis' => 'Formal preservation request',
                'subject_type' => 'payment_order',
                'subject_id' => $order->id,
            ])
            ->assertRedirect();

        $legalRequest = LegalRequest::query()->firstOrFail();
        $this->assertSame('received', $legalRequest->status);
        $this->assertDatabaseHas('legal_holds', [
            'legal_request_id' => $legalRequest->id,
            'subject_type' => $order::class,
            'subject_id' => $order->id,
            'status' => 'active',
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.legal-requests.evidence', $legalRequest));

        $response->assertOk();
        $this->assertNotNull($response->headers->get('X-Evidence-SHA256'));
        $this->assertDatabaseCount('evidence_exports', 1);
        $this->assertSame(1, EvidenceExport::query()->count());
    }

    public function test_active_legal_hold_blocks_personal_data_pruning(): void
    {
        $order = $this->createNaraOrder()->order;
        $order->forceFill(['created_at' => now()->subDays(400)])->save();
        $this->markOrderSettled($order);

        LegalHold::query()->create([
            'subject_type' => $order::class,
            'subject_id' => $order->id,
            'reason' => 'EFCC preservation',
            'status' => 'active',
        ]);

        $this->artisan('nara:prune-personal-data --days=365 --force')->assertSuccessful();

        $this->assertNotNull(DB::table('payment_orders')->where('id', $order->id)->value('creator_email_encrypted'));
    }

    public function test_sar_filing_can_be_created_submitted_and_reviewed(): void
    {
        $order = $this->createNaraOrder()->order;
        $admin = $this->superAdmin();
        $case = ComplianceCase::query()->create([
            'case_number' => 'CASE-TEST-1',
            'type' => 'str',
            'status' => 'investigating',
            'severity' => 'high',
            'payment_order_id' => $order->id,
            'summary' => 'Suspicious activity',
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.filings.store'), [
                'compliance_case_id' => $case->id,
                'filing_type' => 'str',
                'narrative' => 'The beneficiary received multiple unrelated payments and attempted immediate payout.',
                'due_at' => now()->addDays(2)->toDateString(),
            ])
            ->assertRedirect();

        $filing = SarFiling::query()->firstOrFail();
        $this->assertSame('draft', $filing->status);
        $this->assertSame($order->id, $filing->payment_order_id);
        $this->assertDatabaseHas('legal_holds', ['subject_id' => $order->id, 'status' => 'active']);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.filings.submit', $filing), ['reference' => 'NFIU-STR-001'])
            ->assertRedirect();

        $this->assertSame('submitted', $filing->refresh()->status);
        $this->assertSame('NFIU-STR-001', $filing->reference);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.filings.review', $filing), ['status' => 'accepted'])
            ->assertRedirect();

        $this->assertSame('accepted', $filing->refresh()->status);
    }

    public function test_legal_and_filing_pages_render(): void
    {
        $admin = $this->superAdmin();

        foreach (['admin.legal-requests.index', 'admin.filings.index'] as $route) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertOk();
        }
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
