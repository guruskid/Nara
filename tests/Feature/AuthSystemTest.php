<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AuthSystemTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_registration_sends_email_verification_and_does_not_verify_automatically(): void
    {
        Notification::fake();

        $this->post(route('register.store'), [
            'name' => 'New Developer',
            'email' => 'new-dev@example.com',
            'password' => 'StrongPassword!1',
            'password_confirmation' => 'StrongPassword!1',
            'terms_accepted' => '1',
        ])->assertRedirect(route('developer.dashboard'));

        $user = User::query()->where('email', 'new-dev@example.com')->firstOrFail();

        $this->assertNull($user->email_verified_at);
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_email_verification_link_verifies_the_account(): void
    {
        $user = User::create([
            'name' => 'Verify Me',
            'email' => 'verify-me@example.com',
            'password' => 'StrongPassword!1',
            'role' => 'developer',
            'is_active' => true,
        ]);

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ]);

        $this->actingAs($user)->get($url)->assertRedirect(route('developer.dashboard'));

        $this->assertTrue($user->refresh()->hasVerifiedEmail());
    }

    public function test_unverified_developer_cannot_create_api_key(): void
    {
        $user = User::create([
            'name' => 'Unverified',
            'email' => 'unverified@example.com',
            'password' => 'StrongPassword!1',
            'role' => 'developer',
            'is_active' => true,
        ]);

        $this->actingAs($user)->post(route('developer.api-keys.store'), [
            'name' => 'Key',
            'environment' => 'sandbox',
        ])->assertSessionHasErrors('name');

        $this->assertSame(0, $user->apiClients()->count());
    }

    public function test_developer_can_request_and_complete_a_password_reset(): void
    {
        Notification::fake();

        $user = User::create([
            'name' => 'Reset Me',
            'email' => 'reset-me@example.com',
            'password' => 'OldPassword!1',
            'role' => 'developer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->post(route('password.email'), ['email' => $user->email])
            ->assertSessionHasNoErrors();

        Notification::assertSentTo($user, ResetPassword::class);

        $token = Notification::sent($user, ResetPassword::class)->first()->token;

        $this->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword!2',
            'password_confirmation' => 'NewPassword!2',
        ])->assertRedirect(route('developer.dashboard'));

        $this->assertTrue(Hash::check('NewPassword!2', $user->refresh()->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_developer_can_update_profile_and_change_password(): void
    {
        $user = User::create([
            'name' => 'Profile User',
            'email' => 'profile@example.com',
            'password' => 'OldPassword!1',
            'role' => 'developer',
            'is_active' => true,
            'email_verified_at' => now(),
        ]);

        $this->actingAs($user)->patch(route('developer.profile.update'), [
            'name' => 'Updated Name',
            'company_name' => 'Updated Co',
            'phone' => '+2348000000000',
            'email' => 'profile@example.com',
        ])->assertRedirect(route('developer.profile'));

        $this->assertSame('Updated Name', $user->refresh()->name);

        $this->actingAs($user)->put(route('developer.profile.password'), [
            'current_password' => 'OldPassword!1',
            'password' => 'NewPassword!2',
            'password_confirmation' => 'NewPassword!2',
        ])->assertRedirect(route('developer.profile'));

        $this->assertTrue(Hash::check('NewPassword!2', $user->refresh()->password));
    }
}
