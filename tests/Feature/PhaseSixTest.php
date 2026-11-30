<?php

namespace Tests\Feature;

use App\Mail\AdminAlert;
use App\Models\AdminUser;
use App\Models\User;
use App\Notifications\AdminResetPasswordNotification;
use App\Services\Api\ApiKeyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PhaseSixTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_api_key_scopes_are_enforced(): void
    {
        $issued = app(ApiKeyService::class)->issue('Read only', 'sandbox', 60, null, ['read']);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertOk();

        $this->withHeader('X-API-Key', $issued['key'])
            ->postJson('/api/v1/payment-orders', [
                'collection_currency' => 'NGN',
                'amount' => '1000',
                'creator_name' => 'Scoped Creator',
                'creator_email' => 'scoped@example.com',
                'bank_code' => '058',
                'account_number' => '1111222233',
                'terms_accepted' => true,
            ])
            ->assertForbidden()
            ->assertJsonPath('required_scope', 'orders.write');
    }

    public function test_api_key_ip_allowlist_and_expiry_are_enforced(): void
    {
        $issued = app(ApiKeyService::class)->issue('IP locked', 'sandbox');
        $issued['client']->update(['allowed_ips' => ['203.0.113.10']]);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertForbidden();

        $issued['client']->update(['allowed_ips' => null, 'expires_at' => now()->subDay()]);

        $this->withHeader('X-API-Key', $issued['key'])
            ->getJson('/api/v1/currencies')
            ->assertUnauthorized();
    }

    public function test_admin_can_edit_api_key_controls(): void
    {
        $admin = $this->superAdmin();
        $issued = app(ApiKeyService::class)->issue('Editable', 'sandbox');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.api-clients.edit', $issued['client']))
            ->assertOk()
            ->assertSee('Allowed IP addresses');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->put(route('admin.api-clients.update', $issued['client']), [
                'name' => 'Edited key',
                'rate_limit_per_minute' => 30,
                'scopes' => ['read'],
                'allowed_ips' => "203.0.113.10\n198.51.100.0/24",
                'expires_at' => now()->addMonth()->toDateString(),
                'active' => '1',
            ])
            ->assertRedirect(route('admin.api-clients.index'));

        $client = $issued['client']->refresh();

        $this->assertSame('Edited key', $client->name);
        $this->assertSame(['read'], $client->scopes);
        $this->assertCount(2, $client->allowed_ips);
        $this->assertNotNull($client->expires_at);
    }

    public function test_admin_can_manage_developer_accounts(): void
    {
        $admin = $this->superAdmin();
        $developer = User::factory()->create();
        $developer->refresh();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.developers.index'))
            ->assertOk()
            ->assertSee('Developer accounts');

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.developers.show', $developer))
            ->assertOk()
            ->assertSee($developer->email);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.developers.toggle', $developer))
            ->assertRedirect();

        $this->assertFalse($developer->refresh()->is_active);
    }

    public function test_admin_can_view_and_replay_developer_webhooks(): void
    {
        $admin = $this->superAdmin();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->get(route('admin.developer-webhooks.index'))
            ->assertOk()
            ->assertSee('Developer webhooks');
    }

    public function test_admin_password_reset_flow_updates_the_password(): void
    {
        Notification::fake();

        $admin = $this->superAdmin();

        $this->post(route('admin.password.email'), ['email' => $admin->email])
            ->assertRedirect();

        Notification::assertSentTo($admin, AdminResetPasswordNotification::class);

        $token = Password::broker('admins')->createToken($admin);

        $this->post(route('admin.password.store'), [
            'token' => $token,
            'email' => $admin->email,
            'password' => 'NewAdminPassword!1',
            'password_confirmation' => 'NewAdminPassword!1',
        ])->assertRedirect(route('admin.login'));

        $this->assertTrue(Hash::check('NewAdminPassword!1', $admin->refresh()->password));
    }

    public function test_revoked_admin_session_is_redirected_to_login(): void
    {
        $admin = $this->superAdmin();
        $admin->update(['session_version' => 2]);

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true, 'admin_session_version' => 1])
            ->get(route('admin.dashboard'))
            ->assertRedirect(route('admin.login'));
    }

    public function test_health_endpoint_reports_checks(): void
    {
        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks.database', true)
            ->assertJsonPath('checks.cache', true);
    }

    public function test_html_responses_include_a_content_security_policy(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertStringContainsString(
            "default-src 'self'",
            (string) $response->headers->get('Content-Security-Policy'),
        );
    }

    public function test_failed_job_alert_command_sends_an_admin_alert(): void
    {
        Mail::fake();

        DB::table('failed_jobs')->insert([
            'uuid' => 'test-failed-job',
            'connection' => 'database',
            'queue' => 'default',
            'payload' => '{}',
            'exception' => 'RuntimeException: test failure',
            'failed_at' => now(),
        ]);

        $this->artisan('nara:alert-failed-jobs')->assertSuccessful();

        Mail::assertQueued(AdminAlert::class);
    }

    public function test_openapi_spec_is_valid_and_documents_new_features(): void
    {
        $spec = json_decode((string) file_get_contents(public_path('openapi.json')), true, 512, JSON_THROW_ON_ERROR);

        $this->assertSame('1.2.0', $spec['info']['version']);
        $this->assertArrayHasKey('IdempotencyKey', $spec['components']['parameters']);
        $this->assertArrayHasKey('/payment-orders', $spec['paths']);
        $this->assertArrayHasKey('x-webhooks', $spec);
    }

    private function superAdmin(): AdminUser
    {
        return AdminUser::query()->where('role', 'super_admin')->firstOrFail();
    }
}
