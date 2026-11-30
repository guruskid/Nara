<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\BlockedIdentity;
use App\Models\EmailDomainAssessment;
use App\Models\PaymentOrder;
use App\Services\Risk\EmailDomainIntelligenceService;
use App\Services\Risk\FraudRiskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class EmailIntelligenceTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_disposable_email_is_rejected_at_order_creation(): void
    {
        try {
            $this->createNaraOrder(email: 'throwaway@temp-mail.org');
            $this->fail('Expected the disposable email to be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('creator_email', $exception->errors());
            $this->assertStringContainsString('Temporary or disposable', $exception->errors()['creator_email'][0]);
        }

        $this->assertSame(0, PaymentOrder::query()->count());
    }

    public function test_new_temp_mail_patterns_are_blocked_without_a_list_entry(): void
    {
        $service = app(EmailDomainIntelligenceService::class);

        $this->assertTrue($service->isDisposableEmail('user@temp-mail.org'));
        $this->assertTrue($service->isDisposableEmail('user@mail.tm'));
        $this->assertTrue($service->isDisposableEmail('user@brand-new-tempmail.example'));
        $this->assertTrue($service->isDisposableEmail('user@0-mail.com'));
        $this->assertTrue($service->isDisposableEmail('3h2bx518rc@olipii.com'));
        $this->assertFalse($service->isDisposableEmail('user@example.com'));
    }

    public function test_disposable_email_is_rejected_before_bank_verification_in_the_wizard(): void
    {
        $this->post(route('create.currency.store'), ['collection_currency' => 'NGN']);
        $this->post(route('create.amount.store'), ['amount' => '1000', 'expiry_minutes' => 60]);

        $this->from(route('create.beneficiary'))
            ->post(route('create.beneficiary.verify'), [
                'bank_code' => '058',
                'account_number' => '0123456789',
                'creator_name' => 'Temporary User',
                'creator_email' => 'throwaway@mailinator.com',
            ])
            ->assertRedirect(route('create.beneficiary'))
            ->assertSessionHasErrors('creator_email');

        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_disposable_email_is_still_assessed_on_existing_orders(): void
    {
        $order = $this->createNaraOrder(email: 'legacy@example.com')->order;

        $order->update([
            'creator_email_encrypted' => 'throwaway@mailinator.com',
            'creator_email_hash' => hash('sha256', 'throwaway@mailinator.com'),
        ]);

        app(FraudRiskService::class)->assessOrder($order->refresh());

        $assessment = EmailDomainAssessment::query()
            ->where('payment_order_id', $order->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertGreaterThanOrEqual(60, $assessment->risk_score);
        $this->assertSame('mailinator.com', $assessment->domain);
        $this->assertContains('Disposable email domain.', (array) $assessment->triggered_rules);

        $this->assertDatabaseHas('email_domain_profiles', [
            'domain' => 'mailinator.com',
            'is_disposable' => true,
        ]);
    }

    public function test_blocked_email_domain_blocks_order_creation(): void
    {
        BlockedIdentity::query()->create([
            'type' => 'email_domain',
            'value_hash' => hash('sha256', 'scam.test'),
            'label' => 'Known scam domain',
            'reason' => 'Confirmed fraud domain',
            'active' => true,
        ]);

        try {
            $this->createNaraOrder(email: 'victim@scam.test');
            $this->fail('Expected the blocked domain to stop order creation.');
        } catch (ValidationException) {
            // Expected.
        }

        $order = PaymentOrder::query()->latest('id')->firstOrFail();

        $this->assertSame('blocked', $order->risk_status);
        $this->assertSame('cancelled', $order->status->value);
        $this->assertStringContainsString('Email domain is blocklisted.', (string) $order->risk_reason);
    }

    public function test_role_account_and_name_mismatch_are_recorded(): void
    {
        $order = $this->createNaraOrder(email: 'support@example.com')->order;

        $assessment = EmailDomainAssessment::query()
            ->where('payment_order_id', $order->id)
            ->latest('id')
            ->firstOrFail();

        $this->assertContains('Role-style email account.', (array) $assessment->triggered_rules);
        $this->assertContains('Email account does not resemble the creator name.', (array) $assessment->triggered_rules);
    }

    public function test_admin_email_intelligence_page_renders(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();
        $order = $this->createNaraOrder(email: 'info@example.com')->order;
        $order->update([
            'creator_email_encrypted' => 'info@mailinator.com',
            'creator_email_hash' => hash('sha256', 'info@mailinator.com'),
        ]);
        app(FraudRiskService::class)->assessOrder($order->refresh());

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.email-intelligence'))
            ->assertOk()
            ->assertSee('Email and domains')
            ->assertSee('mailinator.com');
    }
}
