<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\DisposableEmailDomain;
use App\Services\Risk\EmailDomainIntelligenceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class DisposableEmailDomainTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_add_and_toggle_a_disposable_domain(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.disposable-emails.store'), [
                'domain' => 'tempmail.example',
                'notes' => 'New provider',
            ])
            ->assertRedirect();

        $domain = DisposableEmailDomain::query()->where('domain', 'tempmail.example')->firstOrFail();
        $this->assertTrue($domain->active);
        $this->assertTrue(app(EmailDomainIntelligenceService::class)->isDisposableEmail('user@tempmail.example'));

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.disposable-emails.toggle', $domain))
            ->assertRedirect();

        $this->assertFalse($domain->refresh()->active);
        $this->assertFalse(app(EmailDomainIntelligenceService::class)->isDisposableEmail('user@tempmail.example'));
    }

    public function test_admin_added_domain_blocks_order_creation(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        DisposableEmailDomain::query()->create([
            'domain' => 'blocked-temp.example',
            'active' => true,
            'source' => 'admin',
            'created_by_admin_id' => $admin->id,
        ]);

        try {
            $this->createNaraOrder(email: 'user@blocked-temp.example');
            $this->fail('Expected the admin-added disposable domain to block order creation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('creator_email', $exception->errors());
        }
    }

    public function test_admin_disposable_email_page_renders(): void
    {
        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.disposable-emails'))
            ->assertOk()
            ->assertSee('Disposable email domains')
            ->assertSee('mailinator.com');
    }
}
