<?php

namespace Tests\Feature;

use App\Models\AdminUser;
use App\Models\PaymentProvider;
use App\Services\Payments\DTO\BankVerificationRequest;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\ProviderHealthService;
use App\Services\Payments\Providers\FincraProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class ProviderHealthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        Mail::fake();

        config([
            'payments.health.failure_threshold' => 3,
            'payments.health.cooldown_seconds' => 120,
        ]);
    }

    public function test_repeated_provider_failures_open_the_circuit_breaker(): void
    {
        Http::fake(['*' => Http::response(['message' => 'upstream down'], 503)]);

        $provider = $this->probeProvider();
        $health = app(ProviderHealthService::class);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            try {
                $this->probe($provider);
                $this->fail('Expected the provider call to fail.');
            } catch (PaymentProviderException) {
                // Expected.
            }
        }

        $this->assertTrue($health->isOpen('fincra-health'));
        $this->assertNotNull($health->openUntil('fincra-health'));

        Http::fake(['*' => Http::response(['ok' => true], 200)]);

        $this->expectException(PaymentProviderException::class);
        $this->expectExceptionMessage('temporarily paused');

        $this->probe($provider);
    }

    public function test_a_successful_call_clears_previous_failure_state(): void
    {
        $health = app(ProviderHealthService::class);

        $health->recordFailure('fincra-health', 'timeout');
        $health->recordFailure('fincra-health', 'timeout');
        $this->assertSame(2, $health->failureCount('fincra-health'));

        $health->recordSuccess('fincra-health');

        $this->assertSame(0, $health->failureCount('fincra-health'));
        $this->assertFalse($health->isOpen('fincra-health'));
        $this->assertNull($health->lastError('fincra-health'));
    }

    public function test_client_errors_do_not_trip_the_circuit_breaker(): void
    {
        Http::fake(['*' => Http::response(['message' => 'invalid request'], 422)]);

        $provider = $this->probeProvider();
        $health = app(ProviderHealthService::class);

        for ($attempt = 1; $attempt <= 4; $attempt++) {
            try {
                $this->probe($provider);
            } catch (PaymentProviderException) {
                // Expected: the provider rejected the request.
            }
        }

        $this->assertFalse($health->isOpen('fincra-health'));
        $this->assertSame(0, $health->failureCount('fincra-health'));
    }

    public function test_super_admin_can_clear_provider_health_state(): void
    {
        $health = app(ProviderHealthService::class);

        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $health->recordFailure('sandbox', 'timeout');
        }

        $this->assertTrue($health->isOpen('sandbox'));

        $admin = AdminUser::query()->where('role', 'super_admin')->firstOrFail();

        $this->actingAs($admin, 'admin')
            ->withSession(['admin_mfa_verified' => true])
            ->post(route('admin.providers.reset-health', 'sandbox'))
            ->assertRedirect();

        $this->assertFalse($health->isOpen('sandbox'));
    }

    private function probeProvider(): FincraProvider
    {
        $model = PaymentProvider::query()->create([
            'name' => 'Fincra Health Probe',
            'slug' => 'fincra-health',
            'driver' => FincraProvider::class,
            'enabled' => true,
            'mode' => 'sandbox',
            'capabilities' => [],
        ]);

        return new FincraProvider($model, [
            'base_url' => 'https://provider.test',
            'api_key' => 'test-key',
            'business_id' => 'test-business',
        ]);
    }

    private function probe(FincraProvider $provider): void
    {
        $provider->verifyBankAccount(new BankVerificationRequest('058', 'GTB', '0123456789'));
    }
}
