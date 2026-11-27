<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Models\AdminUser;
use App\Models\Beneficiary;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_admin_can_be_created_with_the_console_command(): void
    {
        $this->artisan('nara:create-admin', [
            'email' => 'new-admin@getnara.com',
            '--name' => 'New Admin',
            '--password' => 'StrongPassword!1',
            '--role' => 'finance',
        ])->assertSuccessful();

        $this->assertDatabaseHas('admin_users', [
            'email' => 'new-admin@getnara.com',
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
            'email' => 'mfa@getnara.com',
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
            'email' => 'support@getnara.com',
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
            'email' => 'dev-admin@getnara.com',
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
            'email' => 'email-admin@getnara.com',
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
            'email' => 'api-admin@getnara.com',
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
            'email' => 'support2@getnara.com',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::Support->value,
            'mfa_enabled' => true,
            'mfa_secret_encrypted' => Totp::generateSecret(),
            'is_active' => true,
        ]);

        $response = $this->actingAs($support, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->getJson(route('admin.beneficiaries.reveal', $beneficiary));

        $response->assertOk()->assertJson(['account_number' => '0123456789']);
        $this->assertDatabaseHas('admin_activity_logs', ['action' => 'beneficiary.revealed', 'subject_id' => $beneficiary->id]);

        $readOnly = AdminUser::create([
            'name' => 'Read Only',
            'email' => 'readonly@getnara.com',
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
            'email' => 'inactive@getnara.com',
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
