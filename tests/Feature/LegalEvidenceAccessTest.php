<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\EvidenceAccessLink;
use App\Models\LegalRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class LegalEvidenceAccessTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_create_and_revoke_a_time_limited_evidence_link(): void
    {
        $order = $this->createNaraOrder(amount: '1000')->order;
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $legalRequest = LegalRequest::query()->create([
            'reference' => 'LEG-TEST-1',
            'agency' => 'EFCC',
            'agency_case_number' => 'EFCC-1',
            'requester_name' => 'Investigator',
            'request_type' => 'preservation',
            'legal_basis' => 'Test request',
            'status' => 'verified',
            'payment_order_id' => $order->id,
            'received_at' => now(),
        ]);

        $response = $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.legal-requests.access-links.store', $legalRequest), [
                'recipient_name' => 'Investigator',
                'recipient_agency' => 'EFCC',
                'expires_hours' => 24,
                'notes' => 'Case evidence',
            ])
            ->assertRedirect();

        $url = (string) $response->getSession()->get('evidence_access_link');
        $this->assertNotSame('', $url);

        $token = basename(parse_url($url, PHP_URL_PATH));
        $link = EvidenceAccessLink::query()->firstOrFail();

        $this->get(route('law-enforcement.evidence', ['token' => $token]))
            ->assertOk()
            ->assertHeader('X-Evidence-SHA256');

        $this->assertSame(1, $link->refresh()->access_count);
        $this->assertNotNull($link->last_accessed_at);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.legal-requests.access-links.revoke', [$legalRequest, $link]))
            ->assertRedirect();

        $this->get(route('law-enforcement.evidence', ['token' => $token]))
            ->assertNotFound();
    }

    public function test_expired_evidence_link_is_rejected(): void
    {
        $legalRequest = LegalRequest::query()->create([
            'reference' => 'LEG-TEST-2',
            'agency' => 'EFCC',
            'request_type' => 'preservation',
            'legal_basis' => 'Test request',
            'status' => 'verified',
            'received_at' => now(),
        ]);

        $token = 'expired-link-token';
        EvidenceAccessLink::query()->create([
            'legal_request_id' => $legalRequest->id,
            'token_hash' => hash('sha256', $token),
            'recipient_name' => 'Investigator',
            'expires_at' => now()->subMinute(),
        ]);

        $this->get(route('law-enforcement.evidence', ['token' => $token]))
            ->assertNotFound();
    }
}
