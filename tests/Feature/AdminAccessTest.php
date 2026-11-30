<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_finance_navigation_is_limited_to_finance_permissions(): void
    {
        $finance = AdminUser::query()->create([
            'name' => 'Finance User',
            'email' => 'finance-nav@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Finance->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($finance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/commissions')
            ->assertSee('/admin/risk/approvals')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users')
            ->assertDontSee('/admin/queue')
            ->assertDontSee('/admin/risk/blocklist')
            ->assertDontSee('/admin/risk/network')
            ->assertDontSee('/admin/risk/identity-graph')
            ->assertDontSee('/admin/risk/device-intelligence')
            ->assertDontSee('/admin/risk/email-intelligence')
            ->assertDontSee('/admin/risk/disposable-emails');

        foreach ([
            'admin.risk.blocklist',
            'admin.risk.network',
            'admin.risk.identity-graph',
            'admin.risk.device-intelligence',
            'admin.risk.email-intelligence',
            'admin.risk.disposable-emails',
        ] as $route) {
            $this->actingAs($finance, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertForbidden();
        }
    }

    public function test_support_navigation_hides_finance_risk_and_system_links(): void
    {
        $support = AdminUser::query()->create([
            'name' => 'Support User',
            'email' => 'support-nav@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Support->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($support, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/beneficiaries')
            ->assertSee('/admin/payment-reports')
            ->assertSee('/admin/disputes')
            ->assertDontSee('/admin/kyc-review')
            ->assertDontSee('/admin/risk/blocklist')
            ->assertDontSee('/admin/risk/network')
            ->assertDontSee('/admin/risk/identity-graph')
            ->assertDontSee('/admin/risk/device-intelligence')
            ->assertDontSee('/admin/risk/email-intelligence')
            ->assertDontSee('/admin/risk/disposable-emails')
            ->assertDontSee('/admin/commissions')
            ->assertDontSee('/admin/risk/approvals')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users');

        foreach ([
            'admin.kyc-review.index',
            'admin.risk.blocklist',
            'admin.risk.network',
            'admin.risk.identity-graph',
            'admin.risk.device-intelligence',
            'admin.risk.email-intelligence',
            'admin.risk.disposable-emails',
        ] as $route) {
            $this->actingAs($support, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertForbidden();
        }
    }

    public function test_compliance_navigation_gets_kyc_and_fraud_intelligence(): void
    {
        $compliance = AdminUser::query()->create([
            'name' => 'Compliance User',
            'email' => 'compliance-nav@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Compliance->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/kyc-review')
            ->assertSee('/admin/risk/blocklist')
            ->assertSee('/admin/risk/network')
            ->assertSee('/admin/risk/identity-graph')
            ->assertSee('/admin/risk/device-intelligence')
            ->assertSee('/admin/risk/email-intelligence')
            ->assertSee('/admin/risk/disposable-emails')
            ->assertDontSee('/admin/risk/approvals')
            ->assertDontSee('/admin/commissions')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users');

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.kyc-review.index'))
            ->assertOk();

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.risk.blocklist'))
            ->assertOk();

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.commissions.index'))
            ->assertForbidden();

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_super_admin_navigation_keeps_system_links(): void
    {
        $superAdmin = AdminUser::query()->create([
            'name' => 'Super Nav',
            'email' => 'super-nav@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($superAdmin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/settings')
            ->assertSee('/admin/users')
            ->assertSee('/admin/commissions')
            ->assertSee('/admin/risk/approvals');
    }

    public function test_read_only_navigation_is_operational_only(): void
    {
        $readOnly = AdminUser::query()->create([
            'name' => 'Read Only User',
            'email' => 'read-only-nav@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::ReadOnly->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $beneficiary = Beneficiary::query()->create([
            'bank_name' => 'Guaranty Trust Bank',
            'bank_code' => '058',
            'account_number_encrypted' => '0123456789',
            'account_number_hash' => hash('sha256', 'readonly-account'),
            'account_number_last4' => '6789',
            'account_name' => 'Read Only Beneficiary',
            'country' => 'NG',
            'currency' => 'NGN',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/orders')
            ->assertSee('/admin/beneficiaries')
            ->assertSee('/admin/payment-reports')
            ->assertSee('/admin/disputes')
            ->assertDontSee('/admin/refunds')
            ->assertDontSee('/admin/conversions')
            ->assertDontSee('/admin/risk')
            ->assertDontSee('/admin/commissions')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users')
            ->assertDontSee('/admin/live-requests')
            ->assertDontSee('/admin/developers')
            ->assertDontSee('/admin/deletion-requests');

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.index'))
            ->assertOk();

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.beneficiaries.show', $beneficiary))
            ->assertOk();

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.payment-reports.index'))
            ->assertOk();

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.disputes.index'))
            ->assertOk();

        foreach (['admin.risk.index', 'admin.commissions.index', 'admin.settings.index', 'admin.refunds.index'] as $route) {
            $this->actingAs($readOnly, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertForbidden();
        }
    }

    public function test_admin_role_gets_operations_but_not_system_configuration(): void
    {
        $admin = AdminUser::query()->create([
            'name' => 'Operations Admin',
            'email' => 'operations-admin@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Admin->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/risk/blocklist')
            ->assertSee('/admin/kyc-review')
            ->assertSee('/admin/commissions')
            ->assertSee('/admin/risk/approvals')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users')
            ->assertDontSee('/admin/providers')
            ->assertDontSee('/admin/queue');

        foreach (['admin.risk.index', 'admin.kyc-review.index', 'admin.risk.blocklist', 'admin.commissions.index', 'admin.reports.index'] as $route) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertOk();
        }

        foreach (['admin.settings.index', 'admin.users.index', 'admin.providers.index', 'admin.queue.index'] as $route) {
            $this->actingAs($admin, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertForbidden();
        }
    }

    public function test_auditor_role_is_read_only_with_oversight_access(): void
    {
        $auditor = AdminUser::query()->create([
            'name' => 'Auditor User',
            'email' => 'auditor@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Auditor->value,
            'is_active' => true,
            'mfa_enabled' => false,
        ]);

        $this->actingAs($auditor, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.dashboard'))
            ->assertOk()
            ->assertSee('/admin/risk')
            ->assertSee('/admin/kyc-review')
            ->assertSee('/admin/commissions')
            ->assertSee('/admin/reports')
            ->assertDontSee('/admin/settings')
            ->assertDontSee('/admin/users');

        foreach (['admin.risk.index', 'admin.kyc-review.index', 'admin.risk.blocklist', 'admin.commissions.index', 'admin.reports.index', 'admin.refunds.index'] as $route) {
            $this->actingAs($auditor, 'admin')
                ->withSession(['admin_mfa_verified' => true])
                ->get(route($route))
                ->assertOk();
        }

        $order = $this->createNaraOrder(amount: '1000')->order;

        $this->actingAs($auditor, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.risk.blocklist.store'), [
                'type' => 'email',
                'value' => 'blocked@example.com',
                'reason' => 'Auditor must not write',
            ])
            ->assertForbidden();

        $this->actingAs($auditor, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.beneficiaries.reveal', $order->beneficiary))
            ->assertForbidden();

        $this->actingAs($auditor, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_admin_can_be_created_with_the_console_command(): void
    {
        $this->artisan('nara:create-admin', [
            'email' => 'new-admin@usenara.ng',
            '--name' => 'New Admin',
            '--password' => 'StrongPassword!1',
            '--role' => 'finance',
        ])->assertSuccessful();

        $this->assertDatabaseHas('admin_users', [
            'email' => 'new-admin@usenara.ng',
            'name' => 'New Admin',
            'role' => 'finance',
            'is_active' => true,
            'mfa_enabled' => false,
        ]);
    }

    public function test_admin_dashboard_requires_authentication(): void
    {
        $this->get('/admin')->assertRedirect(route('admin.login'));
        $this->get('/admin/orders')->assertRedirect(route('admin.login'));
    }

    public function test_admin_without_mfa_can_access_dashboard_but_is_warned(): void
    {
        $admin = AdminUser::query()->firstOrFail();

        $this->actingAs($admin, 'admin')->get('/admin')->assertOk()->assertSee('MFA is not enabled');
        $this->actingAs($admin, 'admin')->get('/admin/mfa/setup')->assertOk()->assertSee('Scan with your authenticator app');
        $this->actingAs($admin, 'admin')->get(route('admin.security'))->assertOk()->assertSee('Enable email codes');
    }

    public function test_admin_login_requires_the_authenticator_challenge(): void
    {
        $secret = Totp::generateSecret();
        $admin = AdminUser::create([
            'name' => 'MFA Admin',
            'email' => 'mfa@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'StrongPassword!1',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->assertGuest('admin');

        $this->post(route('admin.mfa.challenge.verify'), ['code' => '000000'])
            ->assertSessionHasErrors('code');

        $this->post(route('admin.mfa.challenge.verify'), ['code' => Totp::code($secret)])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin, 'admin');
    }

    public function test_support_role_cannot_access_settings_but_can_view_orders(): void
    {
        $secret = Totp::generateSecret();
        $admin = AdminUser::create([
            'name' => 'Support Admin',
            'email' => 'support@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Support->value,
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.orders.index'))
            ->assertOk();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.settings.index'))
            ->assertForbidden();
    }

    public function test_developer_api_client_next_link_returns_to_api_keys_after_login(): void
    {
        $secret = Totp::generateSecret();
        $admin = AdminUser::create([
            'name' => 'Dev Admin',
            'email' => 'dev-admin@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->get(route('admin.login', ['next' => 'api-clients']))->assertOk();

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'StrongPassword!1',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->post(route('admin.mfa.challenge.verify'), [
            'code' => Totp::code($secret),
        ])->assertRedirect(route('admin.api-clients.index'));
    }

    public function test_admin_can_enable_email_authentication_and_is_challenged_on_next_login(): void
    {
        $admin = AdminUser::create([
            'name' => 'Email Admin',
            'email' => 'email-admin@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_enabled' => false,
            'mfa_email_enabled' => false,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => false])
            ->post(route('admin.security.email.enable'), [
                'current_password' => 'StrongPassword!1',
            ])->assertRedirect(route('admin.security'));

        $this->assertTrue($admin->refresh()->mfa_email_enabled);

        auth('admin')->logout();

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'StrongPassword!1',
        ])->assertRedirect(route('admin.mfa.challenge'));

        $this->get(route('admin.mfa.challenge'))->assertOk()->assertSee('Authenticator code');
    }

    public function test_transaction_table_is_available_to_admins(): void
    {
        $admin = AdminUser::query()->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->get(route('admin.transactions.index'))
            ->assertOk()
            ->assertSee('Transactions')
            ->assertSee('Search by email');
    }

    public function test_super_admin_can_manage_api_clients(): void
    {
        $secret = Totp::generateSecret();
        $admin = AdminUser::create([
            'name' => 'API Admin',
            'email' => 'api-admin@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.api-clients.index'))->assertOk();

        $this->actingAs($admin, 'admin')->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.api-clients.store'), [
                'name' => 'Integration',
                'environment' => 'sandbox',
                'rate_limit_per_minute' => 60,
            ])->assertRedirect(route('admin.api-clients.index'));

        $this->assertDatabaseHas('api_clients', ['name' => 'Integration', 'active' => true]);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'api_client.created']);
    }

    public function test_revealing_a_beneficiary_is_audited_and_role_protected(): void
    {
        $beneficiary = Beneficiary::create([
            'bank_name' => 'Guaranty Trust Bank',
            'bank_code' => '058',
            'account_number_encrypted' => '0123456789',
            'account_number_hash' => hash('sha256', 'test-account'),
            'account_number_last4' => '6789',
            'account_name' => 'Jane Doe',
            'country' => 'NG',
            'currency' => 'NGN',
            'verification_status' => 'verified',
            'verified_at' => now(),
        ]);

        $support = AdminUser::create([
            'name' => 'Support',
            'email' => 'support2@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Support->value,
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Totp::generateSecret(),
            'is_active' => true,
        ]);

        $response = $this->actingAs($support, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->getJson(route('admin.beneficiaries.reveal', $beneficiary));

        $response->assertForbidden();

        $compliance = AdminUser::create([
            'name' => 'Compliance',
            'email' => 'compliance@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Compliance->value,
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Totp::generateSecret(),
            'is_active' => true,
        ]);

        $this->actingAs($compliance, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->getJson(route('admin.beneficiaries.reveal', $beneficiary))
            ->assertOk()
            ->assertJson(['account_number' => '0123456789']);

        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'beneficiary.revealed', 'subject_id' => $beneficiary->id]);

        $readOnly = AdminUser::create([
            'name' => 'Read Only',
            'email' => 'readonly@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::ReadOnly->value,
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Totp::generateSecret(),
            'is_active' => true,
        ]);

        $this->actingAs($readOnly, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->getJson(route('admin.beneficiaries.reveal', $beneficiary))
            ->assertForbidden();
    }

    public function test_inactive_admin_cannot_login(): void
    {
        $admin = AdminUser::create([
            'name' => 'Inactive',
            'email' => 'inactive@usenara.ng',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_enabled' => false,
            'is_active' => false,
        ]);

        $this->post(route('admin.login.store'), [
            'email' => $admin->email,
            'password' => 'StrongPassword!1',
        ])->assertSessionHasErrors('email');

        $this->assertGuest('admin');
    }
}
