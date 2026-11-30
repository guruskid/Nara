<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ApiClient;
use App\Models\User;
use App\Services\Admin\AuditService;
use App\Services\Api\ApiKeyService;
use App\Support\SecureToken;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ApiClientController extends Controller
{
    public function __construct(
        private readonly ApiKeyService $keys,
        private readonly AuditService $audit,
    ) {}

    public function index(Request $request): View
    {
        $query = ApiClient::query()->with('user');

        if ($search = trim((string) $request->query('q'))) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', '%'.$search.'%')
                    ->orWhere('key_prefix', 'like', '%'.$search.'%')
                    ->orWhereHas('user', function ($user) use ($search): void {
                        $user->where('email', 'like', '%'.$search.'%')->orWhere('name', 'like', '%'.$search.'%');
                    });
            });
        }

        return view('admin.api-clients.index', [
            'clients' => $query->latest()->paginate(25)->withQueryString(),
            'developers' => User::query()
                ->where('role', UserRole::Developer->value)
                ->where('is_active', true)
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'environment' => ['required', 'in:sandbox,live'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:10000'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
        ]);

        $issued = $this->keys->issue(
            $validated['name'],
            $validated['environment'],
            (int) $validated['rate_limit_per_minute'],
            $validated['user_id'] ?? null,
        );

        $this->audit->log('api_client.created', 'Created API client '.$issued['client']->name.'.', $issued['client'], [
            'environment' => $issued['client']->environment,
            'rate_limit' => $issued['client']->rate_limit_per_minute,
        ]);

        return redirect()
            ->route('admin.api-clients.index')
            ->with('api_key_created', $issued['key'])
            ->with('success', 'API client created. Copy the key now; it is shown only once.');
    }

    public function edit(ApiClient $client): View
    {
        return view('admin.api-clients.edit', [
            'client' => $client->load('user'),
            'scopes' => ApiClient::SCOPES,
        ]);
    }

    public function update(Request $request, ApiClient $client): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:1', 'max:10000'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'in:'.implode(',', array_keys(ApiClient::SCOPES))],
            'allowed_ips' => ['nullable', 'string', 'max:2000'],
            'expires_at' => ['nullable', 'date'],
            'active' => ['nullable', 'boolean'],
            'require_request_signing' => ['nullable', 'boolean'],
        ]);

        $allowedIps = collect(preg_split('/[\s,]+/', (string) ($validated['allowed_ips'] ?? '')))
            ->filter()
            ->unique()
            ->values();

        foreach ($allowedIps as $ip) {
            if (! $this->isValidIpOrCidr($ip)) {
                throw ValidationException::withMessages([
                    'allowed_ips' => 'Use valid IP addresses or CIDR ranges, one per line.',
                ]);
            }
        }

        $requireSigning = (bool) ($validated['require_request_signing'] ?? false);
        $newSecret = null;

        if ($requireSigning && blank($client->signingSecret())) {
            $newSecret = SecureToken::generate(64);
        }

        $client->update([
            'name' => $validated['name'],
            'rate_limit_per_minute' => (int) $validated['rate_limit_per_minute'],
            'scopes' => array_values($validated['scopes'] ?? []),
            'allowed_ips' => $allowedIps->all() ?: null,
            'expires_at' => $validated['expires_at'] ?? null,
            'active' => (bool) ($validated['active'] ?? false),
            'require_request_signing' => $requireSigning,
            'signing_secret_encrypted' => $newSecret ?? $client->signing_secret_encrypted,
        ]);

        $this->audit->log('api_client.updated', 'Updated API client '.$client->name.'.', $client, [
            'rate_limit' => $client->rate_limit_per_minute,
            'scopes' => $client->scopes,
            'allowed_ips' => $client->allowed_ips,
            'expires_at' => $client->expires_at?->toIso8601String(),
            'active' => $client->active,
        ]);

        $redirect = redirect()->route('admin.api-clients.index')->with('success', 'API client updated.');

        if ($newSecret !== null) {
            $redirect->with('api_signing_secret', $newSecret);
        }

        return $redirect;
    }

    public function rotateSigningSecret(Request $request, ApiClient $client): RedirectResponse
    {
        $secret = SecureToken::generate(64);

        $client->update([
            'signing_secret_encrypted' => $secret,
            'require_request_signing' => true,
        ]);

        $this->audit->log('api_client.signing_secret_rotated', 'Rotated request-signing secret for '.$client->name.'.', $client);

        return redirect()
            ->route('admin.api-clients.edit', $client)
            ->with('success', 'Signing secret rotated. Copy it now; it is shown only once.')
            ->with('api_signing_secret', $secret);
    }

    private function isValidIpOrCidr(string $value): bool
    {
        if (! str_contains($value, '/')) {
            return filter_var($value, FILTER_VALIDATE_IP) !== false;
        }

        [$address, $bits] = explode('/', $value, 2);

        if (filter_var($address, FILTER_VALIDATE_IP) === false || ! is_numeric($bits)) {
            return false;
        }

        $max = str_contains($address, ':') ? 128 : 32;

        return (int) $bits >= 0 && (int) $bits <= $max;
    }

    public function revoke(Request $request, ApiClient $client): RedirectResponse
    {
        $client->update(['active' => false]);

        $this->audit->log('api_client.revoked', 'Revoked API client '.$client->name.'.', $client);

        return back()->with('success', 'API client revoked. Existing keys can no longer authenticate.');
    }
}
