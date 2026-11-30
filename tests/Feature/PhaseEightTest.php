<?php

namespace Tests\Feature;

use App\Mail\OrganisationInvitationMail;
use App\Mail\PayerReportReply;
use App\Models\AdminUser;
use App\Models\DeveloperLiveDocument;
use App\Models\DeveloperLiveRequest;
use App\Models\OrganisationInvitation;
use App\Models\PaymentReport;
use App\Models\Refund;
use App\Models\User;
use App\Services\Api\ApiKeyService;
use App\Services\Orders\OrderService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class PhaseEightTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_developer_api_can_request_a_refund(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $issued = app(ApiKeyService::class)->issue('Refund client', 'sandbox', 60, $user->id);

        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Refund Creator',
            'creator_email' => 'refund@example.com',
            'bank_code' => '058',
            'account_number' => '9090909090',
            'terms_accepted' => true,
            'api_client_id' => $issued['client']->id,
        ])->order;

        $this->markOrderSettled($order, [
            'collection_amount_minor' => 100000,
            'collection_amount' => '1000',
        ]);

        $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'Idempotency-Key' => 'refund-request-1',
        ])->postJson('/api/v1/payment-orders/'.$order->public_reference.'/refunds', [
            'amount' => '250',
            'reason' => 'Customer requested a partial refund',
        ])->assertStatus(202)
            ->assertJsonPath('data.status', 'requested');

        $refund = Refund::query()->firstOrFail();
        $this->assertSame(25000, $refund->amount_minor);
        $this->assertSame($user->id, $refund->requested_by_user_id);

        $this->withHeaders([
            'X-API-Key' => $issued['key'],
            'Idempotency-Key' => 'refund-request-1',
        ])->postJson('/api/v1/payment-orders/'.$order->public_reference.'/refunds', [
            'amount' => '250',
            'reason' => 'Customer requested a partial refund',
        ])->assertOk();

        $this->assertSame(1, Refund::query()->count());
    }

    public function test_admin_can_reply_to_a_payer_report(): void
    {
        $order = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Report Creator',
            'creator_email' => 'report@example.com',
            'bank_code' => '058',
            'account_number' => '9191919191',
            'terms_accepted' => true,
        ])->order;

        $report = PaymentReport::query()->create([
            'payment_order_id' => $order->id,
            'reason' => 'not_received',
            'message' => 'Please check this transfer.',
            'reporter_email' => 'payer@example.com',
            'status' => 'open',
        ]);

        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.payment-reports.reply', $report), [
                'admin_reply' => 'We have confirmed the transfer and contacted the recipient.',
            ])
            ->assertRedirect();

        $this->assertSame('resolved', $report->refresh()->status);
        $this->assertNotNull($report->admin_reply);
        Mail::assertQueued(PayerReportReply::class);
    }

    public function test_email_invitation_can_be_accepted_by_the_matching_user(): void
    {
        $owner = User::factory()->create();
        $owner->refresh();
        $organisation = $owner->personalOrganisation();

        $this->actingAs($owner)->post(route('developer.organisation.members.store'), [
            'email' => 'invitee@example.com',
            'role' => 'developer',
        ])->assertRedirect();

        $invitation = OrganisationInvitation::query()->firstOrFail();
        $this->assertSame('invitee@example.com', $invitation->email);
        Mail::assertQueued(OrganisationInvitationMail::class);

        $token = null;
        Mail::assertQueued(OrganisationInvitationMail::class, function (OrganisationInvitationMail $mail) use (&$token): bool {
            $token = $mail->token;

            return true;
        });

        $invitee = User::factory()->create(['email' => 'invitee@example.com']);
        $invitee->refresh();

        $this->actingAs($invitee)
            ->get(route('developer.organisation.invitations.accept', ['token' => $token]))
            ->assertRedirect(route('developer.organisation.show'));

        $this->assertDatabaseHas('organisation_members', [
            'organisation_id' => $organisation->id,
            'user_id' => $invitee->id,
            'role' => 'developer',
        ]);
    }

    public function test_organisation_branding_is_shown_on_api_payment_pages(): void
    {
        $user = User::factory()->create();
        $user->refresh();
        $issued = app(ApiKeyService::class)->issue('Brand client', 'sandbox', 60, $user->id);
        $issued['client']->organisation->update([
            'brand_name' => 'Acme Payments',
            'brand_color' => '#123456',
        ]);

        $result = app(OrderService::class)->create([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Brand Creator',
            'creator_email' => 'brand@example.com',
            'bank_code' => '058',
            'account_number' => '9292929292',
            'terms_accepted' => true,
            'api_client_id' => $issued['client']->id,
        ]);

        $this->get(route('pay.show', ['token' => $result->publicToken]))
            ->assertOk()
            ->assertSee('Acme Payments')
            ->assertSee('#123456', false);
    }

    public function test_admin_ip_allowlist_blocks_other_addresses(): void
    {
        config(['nara.security.admin_ip_allowlist' => ['203.0.113.10']]);

        $this->get(route('admin.login'))->assertForbidden();
    }

    public function test_kyc_document_retention_deletes_old_completed_documents(): void
    {
        Storage::fake('local');

        $user = User::factory()->create();
        $user->refresh();

        $liveRequest = DeveloperLiveRequest::query()->create([
            'user_id' => $user->id,
            'status' => 'approved',
            'legal_name' => 'Old KYC Ltd',
            'business_type' => 'company',
            'country' => 'NG',
            'representative_name' => 'Old Rep',
            'use_case' => 'Testing retention',
        ]);

        Storage::disk('local')->put('developer-live-documents/old.pdf', 'test');

        $document = DeveloperLiveDocument::query()->create([
            'developer_live_request_id' => $liveRequest->id,
            'type' => 'company_registration',
            'original_name' => 'old.pdf',
            'path' => 'developer-live-documents/old.pdf',
            'mime_type' => 'application/pdf',
            'size' => 4,
            'uploaded_at' => now()->subDays(400),
        ]);

        $document->forceFill(['created_at' => now()->subDays(400)])->save();

        $this->artisan('nara:prune-kyc-documents --days=365 --force')->assertSuccessful();

        $this->assertDatabaseMissing('developer_live_documents', ['id' => $document->id]);
        Storage::disk('local')->assertMissing('developer-live-documents/old.pdf');
    }

    public function test_admin_can_export_activity_logs(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.activity.export'))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
