<?php

namespace Tests\Feature;

use App\Enums\OrderStatus;
use App\Jobs\ProcessSuccessfulPayment;
use App\Mail\AdminAlert;
use App\Mail\BeneficiaryKycRequired;
use App\Mail\BeneficiaryOtpCode;
use App\Mail\BeneficiaryVerificationApproved;
use App\Models\AdminUser;
use App\Models\BeneficiaryKycRecord;
use App\Models\BeneficiaryVerificationToken;
use App\Models\Collection;
use App\Models\PaymentOrder;
use App\Models\SettlementHold;
use App\Services\Api\ApiKeyService;
use App\Services\Compliance\BeneficiaryTokenService;
use App\Services\Compliance\BeneficiaryVerificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class BeneficiaryVerificationTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
        Storage::fake('local');
    }

    public function test_first_time_high_value_payment_is_held_and_can_complete_manual_kyc(): void
    {
        $order = $this->createNaraOrder(amount: '750000')->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 75_000_000,
        ])->assertOk();

        $order->refresh();
        $this->assertTrue($order->requires_review);
        $this->assertSame('review', $order->risk_status);
        $this->assertSame('active', $order->activeSettlementHold()?->hold_status);
        $this->assertSame('unverified', $order->beneficiary->kyc_status);
        $this->assertDatabaseHas('beneficiary_verification_tokens', ['beneficiary_id' => $order->beneficiary_id]);

        $url = null;
        Mail::assertQueued(BeneficiaryKycRequired::class, function (BeneficiaryKycRequired $mail) use (&$url): bool {
            $url = $mail->verificationUrl;

            return true;
        });

        $this->assertNotNull($url);
        $token = basename(parse_url($url, PHP_URL_PATH));

        $this->get($url)
            ->assertOk()
            ->assertSee('Verify your identity')
            ->assertSee('We sent a 6-digit code');

        $code = null;
        Mail::assertQueued(BeneficiaryOtpCode::class, function (BeneficiaryOtpCode $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post(route('beneficiary.verify.unlock', ['token' => $token]), ['code' => $code])
            ->assertRedirect(route('beneficiary.verify.show', ['token' => $token]));

        $this->get(route('beneficiary.verify.show', ['token' => $token]))->assertSee('Full legal name');

        $this->post(route('beneficiary.verify.submit', ['token' => $token]), [
            'full_name' => 'Verified Beneficiary',
            'date_of_birth' => '1990-01-01',
            'phone' => '+2348012345678',
            'address' => 'Lagos, Nigeria',
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'consent' => '1',
        ])->assertOk();

        $beneficiary = $order->beneficiary->refresh();
        $this->assertSame('pending', $beneficiary->kyc_status);
        $this->assertNotNull(BeneficiaryVerificationToken::query()->first()->used_at);
        Mail::assertQueued(AdminAlert::class);

        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.beneficiaries.approve', $beneficiary), [
                'note' => 'Details match the document and bank account owner.',
            ])
            ->assertRedirect();

        $this->assertSame('verified', $beneficiary->refresh()->kyc_status);
        $this->assertSame('released', SettlementHold::query()->first()->refresh()->hold_status);
        Mail::assertQueued(BeneficiaryVerificationApproved::class);
    }

    public function test_high_value_compliance_hold_is_released_after_kyc_approval(): void
    {
        $order = $this->createNaraOrder(amount: '10000000')->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 1_000_000_000,
        ])->assertOk();

        $order->refresh();
        $hold = $order->activeSettlementHold();

        $this->assertNotNull($hold);
        $this->assertStringContainsString('Beneficiary identity verification', $hold->hold_reason);

        $beneficiary = $order->beneficiary->refresh();
        $this->assertSame('unverified', $beneficiary->kyc_status);

        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.beneficiaries.approve', $beneficiary), [
                'note' => 'Details match the document and bank account owner.',
            ])
            ->assertRedirect();

        $this->assertSame('verified', $beneficiary->refresh()->kyc_status);
        $this->assertSame('released', $hold->refresh()->hold_status);
        $this->assertSame('clear', $order->refresh()->risk_status);
        $this->assertFalse($order->requires_review);

        // The release path queues ProcessSuccessfulPayment after commit. Run it
        // explicitly here because RefreshDatabase keeps the test in a transaction.
        ProcessSuccessfulPayment::dispatchSync($order->id);

        $this->assertDatabaseHas('settlements', ['payment_order_id' => $order->id]);
    }

    public function test_admin_can_review_submitted_kyc_and_request_resubmission(): void
    {
        $order = $this->createNaraOrder(amount: '750000')->order;

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 75_000_000,
        ])->assertOk();

        $url = null;
        Mail::assertQueued(BeneficiaryKycRequired::class, function (BeneficiaryKycRequired $mail) use (&$url): bool {
            $url = $mail->verificationUrl;

            return true;
        });

        $token = basename(parse_url((string) $url, PHP_URL_PATH));

        $this->post(route('beneficiary.verify.otp', ['token' => $token]))->assertRedirect();

        $code = null;
        Mail::assertQueued(BeneficiaryOtpCode::class, function (BeneficiaryOtpCode $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post(route('beneficiary.verify.unlock', ['token' => $token]), ['code' => $code])
            ->assertRedirect(route('beneficiary.verify.show', ['token' => $token]));

        $this->post(route('beneficiary.verify.submit', ['token' => $token]), [
            'full_name' => 'Review Me Beneficiary',
            'date_of_birth' => '1991-02-03',
            'phone' => '+2348012345678',
            'address' => '12 Review Street, Lagos',
            'id_type' => 'nin',
            'id_number' => '12345678901',
            'id_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
            'consent' => '1',
        ])->assertOk();

        $admin = $this->superAdmin();
        $beneficiary = $order->beneficiary->refresh();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.kyc-review.index'))
            ->assertOk()
            ->assertSee('KYC review')
            ->assertSee('Review Me Beneficiary')
            ->assertSee('NIN');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.beneficiaries.show', $beneficiary))
            ->assertOk()
            ->assertSee('Latest KYC submission')
            ->assertSee('Review Me Beneficiary')
            ->assertSee('12 Review Street, Lagos')
            ->assertSee('12345678901')
            ->assertSee('Approve and release settlement')
            ->assertSee('Request resubmission');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.show', $order))
            ->assertOk()
            ->assertSee('Beneficiary KYC')
            ->assertSee('Review Me Beneficiary')
            ->assertSee('12 Review Street, Lagos')
            ->assertSee('Open KYC review');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.beneficiaries.request-resubmission', $beneficiary), [
                'reason' => 'The uploaded document is blurred. Upload a clear copy.',
            ])
            ->assertRedirect();

        $record = BeneficiaryKycRecord::query()->latest('id')->firstOrFail();

        $this->assertSame('rejected', $record->verification_status);
        $this->assertTrue((bool) ($record->metadata['resubmission_requested'] ?? false));
        $this->assertSame('pending', $beneficiary->refresh()->kyc_status);
        $this->assertSame(2, BeneficiaryVerificationToken::query()->count());

        Mail::assertQueued(BeneficiaryKycRequired::class, function (BeneficiaryKycRequired $mail): bool {
            return $mail->reason === 'The uploaded document is blurred. Upload a clear copy.';
        });
    }

    public function test_kyc_rejects_applicants_under_18(): void
    {
        $order = $this->createNaraOrder()->order;
        $issued = app(BeneficiaryTokenService::class)->issue($order->beneficiary, $order);
        $token = $issued['token'];

        $this->get(route('beneficiary.verify.show', ['token' => $token]))->assertOk();

        $code = null;
        Mail::assertQueued(BeneficiaryOtpCode::class, function (BeneficiaryOtpCode $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $this->post(route('beneficiary.verify.unlock', ['token' => $token]), ['code' => $code])
            ->assertRedirect(route('beneficiary.verify.show', ['token' => $token]));

        $this->from(route('beneficiary.verify.show', ['token' => $token]))
            ->post(route('beneficiary.verify.submit', ['token' => $token]), [
                'full_name' => 'Under Age Applicant',
                'date_of_birth' => now()->subYears(17)->toDateString(),
                'phone' => '+2348012345678',
                'address' => 'Lagos, Nigeria',
                'id_type' => 'nin',
                'id_number' => '12345678901',
                'id_document' => UploadedFile::fake()->create('id.pdf', 100, 'application/pdf'),
                'consent' => '1',
            ])
            ->assertRedirect(route('beneficiary.verify.show', ['token' => $token]))
            ->assertSessionHasErrors([
                'date_of_birth' => 'You must be at least 18 years old to complete KYC.',
            ]);

        $this->assertDatabaseCount('beneficiary_kyc_records', 0);
    }

    public function test_verified_beneficiary_reuses_kyc_for_a_smaller_payment(): void
    {
        $order = $this->createNaraOrder(amount: '200000', accountNumber: '1122334455')->order;
        $beneficiary = $order->beneficiary;
        $beneficiary->update([
            'kyc_status' => 'verified',
            'status' => 'active',
            'verified_at' => now(),
        ]);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 20_000_000,
        ])->assertOk();

        $order->refresh();
        $this->assertFalse($order->requires_review);
        $this->assertNull($order->activeSettlementHold());
        Mail::assertNotQueued(BeneficiaryKycRequired::class);
    }

    public function test_new_bank_account_for_verified_profile_requires_reverification(): void
    {
        $first = $this->createNaraOrder(amount: '200000', accountNumber: '3344556677')->order;
        $first->beneficiary->update(['kyc_status' => 'verified', 'status' => 'active', 'verified_at' => now()]);

        $second = $this->createNaraOrder(amount: '200000', accountNumber: '4455667788')->order;

        $this->assertSame($first->beneficiary->beneficiary_uuid, $second->beneficiary->beneficiary_uuid);
        $this->assertSame('pending', $second->beneficiary->kyc_status);
        $this->assertCount(2, $first->beneficiary->allBankAccounts());

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $second->public_reference,
            'amount_minor' => 20_000_000,
        ])->assertOk();

        $this->assertNotNull($second->refresh()->activeSettlementHold());
    }

    public function test_cumulative_payments_hold_all_outstanding_orders_for_a_beneficiary(): void
    {
        $first = $this->createNaraOrder(amount: '300000', accountNumber: '6677889900')->order;
        $second = $this->createNaraOrder(amount: '300000', accountNumber: '6677889900')->order;

        foreach ([$first, $second] as $index => $order) {
            $order->forceFill([
                'status' => OrderStatus::Paid->value,
                'paid_at' => now(),
                'collection_amount_minor' => 30_000_000,
                'collection_amount' => '300000',
            ])->save();

            Collection::query()->create([
                'payment_order_id' => $order->id,
                'provider' => 'sandbox',
                'provider_transaction_id' => 'CUM-'.$index,
                'amount_minor' => 30_000_000,
                'amount' => '300000',
                'currency' => 'NGN',
                'transaction_reference' => $order->public_reference,
                'status' => 'received',
                'paid_at' => now(),
            ]);
        }

        app(BeneficiaryVerificationService::class)->evaluatePayment($second->refresh());

        $this->assertSame(2, SettlementHold::query()
            ->whereIn('payment_order_id', [$first->id, $second->id])
            ->where('hold_status', 'active')
            ->count());
    }

    public function test_expired_and_used_tokens_are_rejected(): void
    {
        $order = $this->createNaraOrder()->order;

        $issued = app(BeneficiaryTokenService::class)->issue($order->beneficiary, $order);
        $issued['model']->update(['expires_at' => now()->subMinute()]);

        $this->get(route('beneficiary.verify.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSee('This verification link is not available');

        $issued2 = app(BeneficiaryTokenService::class)->issue($order->beneficiary, $order);
        $issued2['model']->update(['used_at' => now()]);

        $this->get(route('beneficiary.verify.show', ['token' => $issued2['token']]))
            ->assertOk()
            ->assertSee('This verification link is not available');
    }

    public function test_suspended_beneficiary_cannot_settle_automatically(): void
    {
        $order = $this->createNaraOrder(amount: '200000', accountNumber: '2233445566')->order;
        $order->beneficiary->update(['kyc_status' => 'verified', 'status' => 'suspended', 'verified_at' => now()]);

        $this->sendSandboxCollectionWebhook([
            'order_reference' => $order->public_reference,
            'amount_minor' => 20_000_000,
        ])->assertOk();

        $this->assertNotNull($order->refresh()->activeSettlementHold());
        $this->assertSame('suspended', $order->beneficiary->refresh()->status);
    }

    public function test_kyc_webhook_requires_a_valid_signature_and_updates_the_record(): void
    {
        config(['compliance.kyc_provider.webhook_secret' => 'kyc-secret']);

        $order = $this->createNaraOrder()->order;
        $record = BeneficiaryKycRecord::query()->create([
            'beneficiary_id' => $order->beneficiary_id,
            'provider' => 'http',
            'provider_reference' => 'KYC-REF-1',
            'verification_type' => 'identity',
            'verification_status' => 'pending',
            'submitted_at' => now(),
        ]);

        $payload = json_encode(['reference' => 'KYC-REF-1', 'status' => 'verified'], JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $payload, 'kyc-secret');

        $this->call('POST', '/webhooks/kyc', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KYC_SIGNATURE' => $signature,
        ], $payload)->assertOk();

        $this->assertSame('verified', $record->refresh()->verification_status);
        $this->assertSame('verified', $order->beneficiary->refresh()->kyc_status);

        $this->call('POST', '/webhooks/kyc', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_KYC_SIGNATURE' => 'invalid',
        ], $payload)->assertStatus(400);
    }

    public function test_api_created_orders_cannot_bypass_beneficiary_verification(): void
    {
        $issued = app(ApiKeyService::class)->issue('Compliance client', 'sandbox');

        $reference = $this->withHeader('X-API-Key', $issued['key'])->postJson('/api/v1/payment-orders', [
            'collection_currency' => 'NGN',
            'amount' => '750000',
            'creator_name' => 'API Compliance',
            'creator_email' => 'api-compliance@example.com',
            'bank_code' => '058',
            'account_number' => '5566778899',
            'terms_accepted' => true,
        ])->assertCreated()->json('data.reference');

        $this->withHeader('X-API-Key', $issued['key'])
            ->postJson('/api/v1/sandbox/payment-orders/'.$reference.'/pay')
            ->assertStatus(202);

        $order = PaymentOrder::query()->where('public_reference', $reference)->firstOrFail();

        $this->assertTrue($order->requires_review);
        $this->assertNotNull($order->activeSettlementHold());

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/payment-orders/'.$reference)
            ->assertOk()
            ->assertJsonPath('data.verification_required', true);
    }

    public function test_beneficiary_admin_pages_render(): void
    {
        $admin = $this->superAdmin();
        $order = $this->createNaraOrder()->order;

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.beneficiaries.show', $order->beneficiary))
            ->assertOk()
            ->assertSee('KYC records');
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
