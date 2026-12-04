<?php

namespace App\Services\Payments\Providers;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Models\PaymentProvider;
use App\Services\Payments\Contracts\PaymentProviderInterface;
use App\Services\Payments\DTO\ProviderCapabilities;
use App\Services\Payments\Exceptions\PaymentProviderException;
use App\Services\Payments\Exceptions\ProviderTimeoutException;
use App\Services\Payments\Exceptions\UnsupportedCapabilityException;
use App\Services\Payments\ProviderHealthService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

abstract class AbstractProvider implements PaymentProviderInterface
{
    /**
     * @param  array<string, mixed>  $config
     */
    public function __construct(
        protected readonly PaymentProvider $provider,
        protected readonly array $config,
    ) {}

    public function slug(): string
    {
        return $this->provider->slug;
    }

    public function name(): string
    {
        return $this->provider->name;
    }

    public function isSandbox(): bool
    {
        return $this->provider->isSandbox()
            || str_contains((string) ($this->config['base_url'] ?? ''), 'sandbox')
            || app()->environment(['local', 'testing']);
    }

    public function capabilities(): ProviderCapabilities
    {
        return ProviderCapabilities::fromModel($this->provider);
    }

    public function providerSupportsCurrency(Currency $currency): bool
    {
        return $this->provider->supportsCollectionCurrency($currency);
    }

    /**
     * @return array<int, Currency>
     */
    public function supportedCollectionCurrencies(): array
    {
        return collect($this->provider->collection_currencies ?? [])
            ->map(fn (mixed $value): ?Currency => Currency::tryFrom((string) $value))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    abstract protected function authHeaders(): array;

    protected function baseUrl(): string
    {
        return rtrim((string) ($this->config['base_url'] ?? ''), '/');
    }

    /**
     * @param  array<string, mixed>  $query
     */
    protected function get(string $path, array $query = []): array
    {
        return $this->send('get', $path, $query);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function post(string $path, array $data = []): array
    {
        return $this->send('post', $path, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function put(string $path, array $data = []): array
    {
        return $this->send('put', $path, $data);
    }

    protected function delete(string $path): array
    {
        return $this->send('delete', $path);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function send(string $method, string $path, array $data = []): array
    {
        $health = app(ProviderHealthService::class);
        $health->assertAvailable($this->slug());
        $startedAt = hrtime(true);

        try {
            /** @var PendingRequest $request */
            $request = Http::baseUrl($this->baseUrl())
                ->withHeaders(array_merge([
                    'Accept' => 'application/json',
                    'Content-Type' => 'application/json',
                ], $this->authHeaders()))
                ->connectTimeout((int) config('payments.http.connect_timeout', 10))
                ->timeout((int) config('payments.http.timeout', 20))
                ->retry(
                    (int) config('payments.http.retry_times', 2),
                    (int) config('payments.http.retry_sleep_ms', 250),
                    function (\Throwable $exception): bool {
                        return $exception instanceof ConnectionException;
                    },
                    throw: false,
                );

            Log::debug('Payment provider request', [
                'provider' => $this->slug(),
                'method' => $method,
                'path' => $path,
                'payload' => $this->redact($data),
            ]);

            /** @var Response $response */
            $response = $request->{$method}($path, $data);
        } catch (ConnectionException $exception) {
            $health->recordFailure($this->slug(), 'Connection failure or timeout: '.$exception->getMessage());

            throw new ProviderTimeoutException($this->name(), $exception->getMessage());
        }

        if ($response->failed()) {
            if ($response->serverError()) {
                $health->recordFailure($this->slug(), 'HTTP '.$response->status().' from '.$path);
            } else {
                $health->recordSuccess($this->slug());
            }

            Log::warning('Payment provider request failed', [
                'provider' => $this->slug(),
                'method' => $method,
                'path' => $path,
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 2000),
            ]);

            throw new PaymentProviderException(
                $this->extractErrorMessage($response),
                ['provider' => $this->slug(), 'status' => $response->status()],
                $response->status(),
            );
        }

        $json = $response->json();

        if (! is_array($json)) {
            $health->recordFailure($this->slug(), 'Non-JSON provider response from '.$path);

            throw new PaymentProviderException('Provider returned a non-JSON response.', ['provider' => $this->slug()]);
        }

        $health->recordSuccess($this->slug(), (int) round((hrtime(true) - $startedAt) / 1_000_000));

        return $json;
    }

    protected function extractErrorMessage(Response $response): string
    {
        $json = $response->json();

        foreach (['message', 'error', 'detail', 'responseMessage'] as $key) {
            if (is_string($json[$key] ?? null) && $json[$key] !== '') {
                return $json[$key];
            }
        }

        return sprintf('%s request failed with HTTP %d.', $this->name(), $response->status());
    }

    protected function unsupported(ProviderCapability $capability): never
    {
        throw new UnsupportedCapabilityException($this->name(), $capability);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function redact(array $data): array
    {
        foreach (['apiKey', 'secretKey', 'authorization', 'accountNumber', 'account_number', 'bvn', 'nin'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = '***';
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function requireConfig(string ...$keys): void
    {
        $missing = [];

        foreach ($keys as $key) {
            if (blank($this->config[$key] ?? null)) {
                $missing[] = $key;
            }
        }

        if ($missing !== []) {
            throw new PaymentProviderException(sprintf(
                '%s is not fully configured. Missing: %s. No live request was attempted.',
                $this->name(),
                implode(', ', $missing),
            ), ['provider' => $this->slug(), 'missing' => $missing]);
        }
    }
}
