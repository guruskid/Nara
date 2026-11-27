<?php

namespace Tests\Feature;

use App\Enums\AdminRole;
use App\Enums\UserRole;
use App\Models\AdminUser;
use App\Models\ApiClient;
use App\Models\User;
use App\Services\Api\ApiKeyService;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DeveloperPortalTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_developer_can_register_and_is_redirected_to_dashboard(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Dev User',
            'company_name' => 'Dev Co',
            'email' => 'dev@example.com',
            'password' => 'StrongPassword!1',
            'password_confirmation' => 'StrongPassword!1',
            'terms_accepted' => '1',
        ]);

        $response->assertRedirect(route('developer.dashboard'));
        $this->assertAuthenticated();

        $user = User::query()->where('email', 'dev@example.com')->firstOrFail();
        $this->assertSame(UserRole::Developer, $user->role);

        $this->get(route('developer.dashboard'))->assertOk()->assertSee('Welcome, Dev User');
    }

    public function test_developer_can_login_normally(): void
    {
        $user = User::create([
            'name' => 'Existing Dev',
            'email' => 'existing@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'StrongPassword!1',
        ])->assertRedirect(route('developer.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_admin_credentials_are_rejected_on_developer_login(): void
    {
        AdminUser::create([
            'name' => 'Admin Only',
            'email' => 'admin-only@getnara.com',
            'password' => 'StrongPassword!1',
            'role' => AdminRole::SuperAdmin->value,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => 'admin-only@getnara.com',
            'password' => 'StrongPassword!1',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertGuest('admin');
    }

    public function test_developer_with_authenticator_app_gets_code_challenge(): void
    {
        $secret = Totp::generateSecret();
        $user = User::create([
            'name' => 'MFA Developer',
            'email' => 'mfa-dev@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'mfa_secret_encrypted' => $secret,
            'mfa_enabled' => true,
            'is_active' => true,
        ]);

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'StrongPassword!1',
        ])->assertRedirect(route('login.mfa.challenge'));

        $this->assertGuest();

        $this->post(route('login.mfa.challenge.verify'), ['code' => Totp::code($secret)])
            ->assertRedirect(route('developer.dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_developer_can_enable_email_authentication_from_security_page(): void
    {
        $user = User::create([
            'name' => 'Email MFA Dev',
            'email' => 'email-mfa@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)->get(route('developer.security'))->assertOk()->assertSee('Enable email codes');

        $this->actingAs($user)->post(route('developer.security.email.enable'), [
            'current_password' => 'StrongPassword!1',
        ])->assertRedirect(route('developer.security'));

        $this->assertTrue($user->refresh()->mfa_email_enabled);
    }

    public function test_guest_cannot_access_developer_dashboard(): void
    {
        $this->get(route('developer.dashboard'))->assertRedirect(route('login'));
    }

    public function test_developer_can_create_and_revoke_own_api_key(): void
    {
        $user = User::create([
            'name' => 'Key Owner',
            'email' => 'owner@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)->post(route('developer.api-keys.store'), ['name' => 'Staging'])
            ->assertRedirect(route('developer.dashboard'))
            ->assertSessionHas('api_key_created');

        $client = ApiClient::query()->where('name', 'Staging')->firstOrFail();
        $this->assertSame($user->id, $client->user_id);
        $this->assertSame('sandbox', $client->environment);

        $this->actingAs($user)->post(route('developer.api-keys.revoke', $client))
            ->assertRedirect();

        $this->assertFalse($client->refresh()->active);
    }

    public function test_developer_cannot_revoke_another_developers_key(): void
    {
        $owner = User::create([
            'name' => 'Owner',
            'email' => 'owner2@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $other = User::create([
            'name' => 'Other',
            'email' => 'other@example.com',
            'password' => 'StrongPassword!1',
            'role' => UserRole::Developer->value,
            'is_active' => true,
            'email_verified_at' => now(),
        ]);
        $client = app(ApiKeyService::class)->issue('Owner key', 'sandbox', 60, $owner->id)['client'];

        $this->actingAs($other)->post(route('developer.api-keys.revoke', $client))->assertForbidden();
        $this->assertTrue($client->refresh()->active);
    }

    public function test_admin_email_cannot_be_registered_as_developer(): void
    {
        $this->post(route('register.store'), [
            'name' => 'Conflict',
            'email' => 'admin@getnara.com',
            'password' => 'StrongPassword!1',
            'password_confirmation' => 'StrongPassword!1',
            'terms_accepted' => '1',
        ])->assertSessionHasErrors('email');
    }
}
