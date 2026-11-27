<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class TurnstileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_captcha_is_skipped_when_not_enabled(): void
    {
        $this->post(route('contact.submit'), [
            'name' => 'Test',
            'email' => 'test@example.com',
            'subject' => 'Hello',
            'message' => 'This is a sufficiently long message for testing.',
        ])->assertRedirect()->assertSessionHasNoErrors();
    }

    public function test_enabled_captcha_accepts_a_verified_token(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'site-key',
            'services.turnstile.secret_key' => 'secret-key',
        ]);

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => true]),
        ]);

        $this->post(route('contact.submit'), [
            'name' => 'Test',
            'email' => 'test@example.com',
            'subject' => 'Hello',
            'message' => 'This is a sufficiently long message for testing.',
            'cf-turnstile-response' => 'valid-token',
        ])->assertRedirect()->assertSessionHasNoErrors();

        Http::assertSent(fn ($request): bool => $request->url() === 'https://challenges.cloudflare.com/turnstile/v0/siteverify'
            && $request['response'] === 'valid-token');
    }

    public function test_enabled_captcha_rejects_invalid_or_missing_tokens(): void
    {
        config([
            'services.turnstile.enabled' => true,
            'services.turnstile.site_key' => 'site-key',
            'services.turnstile.secret_key' => 'secret-key',
        ]);

        Http::fake([
            'challenges.cloudflare.com/turnstile/v0/siteverify' => Http::response(['success' => false]),
        ]);

        $payload = [
            'name' => 'Test',
            'email' => 'test@example.com',
            'subject' => 'Hello',
            'message' => 'This is a sufficiently long message for testing.',
        ];

        $this->post(route('contact.submit'), $payload)
            ->assertSessionHasErrors('cf-turnstile-response');

        $this->post(route('contact.submit'), $payload + ['cf-turnstile-response' => 'invalid'])
            ->assertSessionHasErrors('cf-turnstile-response');
    }
}
