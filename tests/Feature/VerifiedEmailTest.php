<?php

namespace Tests\Feature;

use App\Mail\BeneficiaryOtpCode;
use App\Mail\CreatorEmailOtp;
use App\Models\VerifiedEmailToken;
use App\Services\Compliance\BeneficiaryTokenService;
use App\Services\Compliance\VerifiedEmailService;
use App\Services\Orders\OrderWizard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Tests\Support\CreatesNaraOrders;
use Tests\TestCase;

class VerifiedEmailTest extends TestCase
{
    use CreatesNaraOrders;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();
    }

    public function test_verified_email_token_matches_only_the_same_email(): void
    {
        $service = app(VerifiedEmailService::class);
        $token = $service->remember('returning@example.com', Request::create('/'));

        $request = Request::create('/');
        $request->cookies->set(VerifiedEmailService::COOKIE, $token);

        $this->assertTrue($service->isVerified($request, 'returning@example.com'));
        $this->assertFalse($service->isVerified($request, 'someone-else@example.com'));
    }

    public function test_expired_verified_email_token_is_rejected(): void
    {
        $service = app(VerifiedEmailService::class);
        $token = $service->remember('expired@example.com', Request::create('/'));

        VerifiedEmailToken::query()->update(['expires_at' => now()->subMinute()]);

        $request = Request::create('/');
        $request->cookies->set(VerifiedEmailService::COOKIE, $token);

        $this->assertFalse($service->isVerified($request, 'expired@example.com'));
    }

    public function test_returning_creator_skips_otp_with_a_valid_cookie(): void
    {
        $email = 'returning@example.com';
        $service = app(VerifiedEmailService::class);
        $token = $service->remember($email, Request::create('/'));

        $this->fillWizard($email);

        $this->withCookie(VerifiedEmailService::COOKIE, $token)
            ->get(route('create.verify-email'))
            ->assertRedirect(route('create.review'));

        $this->withCookie(VerifiedEmailService::COOKIE, $token)
            ->post(route('create.verify-email.send'))
            ->assertRedirect(route('create.review'));

        Mail::assertNotQueued(CreatorEmailOtp::class);
    }

    public function test_verification_page_sends_the_code_automatically_without_duplicates(): void
    {
        $this->fillWizard('auto-send@example.com');

        $this->get(route('create.verify-email'))
            ->assertOk()
            ->assertSee('We sent a 6-digit code')
            ->assertSee('auto-send@example.com');

        Mail::assertQueued(CreatorEmailOtp::class, 1);

        $this->get(route('create.verify-email'))->assertOk();

        Mail::assertQueued(CreatorEmailOtp::class, 1);
    }

    public function test_verification_page_does_not_send_a_code_to_a_disposable_email(): void
    {
        $this->fillWizard('auto@temp-mail.org');

        $this->get(route('create.verify-email'))
            ->assertRedirect(route('create.beneficiary'))
            ->assertSessionHasErrors('creator_email');

        Mail::assertNotQueued(CreatorEmailOtp::class);
    }

    public function test_creator_otp_issues_a_remembered_email_cookie(): void
    {
        $email = 'otp-once@example.com';
        $this->fillWizard($email);

        $this->post(route('create.verify-email.send'))->assertRedirect();

        $code = null;
        Mail::assertQueued(CreatorEmailOtp::class, function (CreatorEmailOtp $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $response = $this->post(route('create.verify-email.verify'), ['code' => $code]);
        $response->assertRedirect(route('create.review'));

        $this->assertDatabaseCount('verified_email_tokens', 1);

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === VerifiedEmailService::COOKIE);

        $this->assertNotNull($cookie);

        app(OrderWizard::class)->clear();
        $this->fillWizard($email);

        $this->withUnencryptedCookie(VerifiedEmailService::COOKIE, $cookie->getValue())
            ->get(route('create.verify-email'))
            ->assertRedirect(route('create.review'));

        Mail::assertQueued(CreatorEmailOtp::class, 1);
    }

    public function test_previously_verified_email_skips_beneficiary_otp(): void
    {
        $order = $this->createNaraOrder()->order;
        $issued = app(BeneficiaryTokenService::class)->issue($order->beneficiary, $order);
        $email = (string) $order->beneficiary->email();

        $token = app(VerifiedEmailService::class)->remember($email, Request::create('/'));

        $this->withCookie(VerifiedEmailService::COOKIE, $token)
            ->get(route('beneficiary.verify.show', ['token' => $issued['token']]))
            ->assertOk()
            ->assertSee('Full legal name');

        $this->withCookie(VerifiedEmailService::COOKIE, $token)
            ->post(route('beneficiary.verify.otp', ['token' => $issued['token']]))
            ->assertRedirect();

        Mail::assertNotQueued(BeneficiaryOtpCode::class);
    }

    public function test_beneficiary_otp_issues_a_remembered_email_cookie(): void
    {
        $order = $this->createNaraOrder()->order;
        $issued = app(BeneficiaryTokenService::class)->issue($order->beneficiary, $order);

        $this->post(route('beneficiary.verify.otp', ['token' => $issued['token']]))->assertRedirect();

        $code = null;
        Mail::assertQueued(BeneficiaryOtpCode::class, function (BeneficiaryOtpCode $mail) use (&$code): bool {
            $code = $mail->code;

            return true;
        });

        $response = $this->post(route('beneficiary.verify.unlock', ['token' => $issued['token']]), ['code' => $code]);
        $response->assertRedirect(route('beneficiary.verify.show', ['token' => $issued['token']]));

        $this->assertDatabaseCount('verified_email_tokens', 1);

        $cookie = collect($response->headers->getCookies())
            ->first(fn ($cookie): bool => $cookie->getName() === VerifiedEmailService::COOKIE);

        $this->assertNotNull($cookie);
    }

    private function fillWizard(string $email): void
    {
        app(OrderWizard::class)->merge([
            'collection_currency' => 'NGN',
            'settlement_currency' => 'NGN',
            'amount' => '1000',
            'expiry_minutes' => 60,
            'creator_name' => 'Returning Creator',
            'creator_email' => $email,
            'creator_phone' => '+2348012345678',
            'bank_code' => '058',
            'bank_name' => 'Guaranty Trust Bank',
            'account_number' => '0123456789',
            'account_name' => 'Returning Creator',
        ]);
    }
}
