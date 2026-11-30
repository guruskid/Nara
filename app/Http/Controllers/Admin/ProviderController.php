<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Enums\ProviderCapability;
use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use App\Models\SystemSetting;
use App\Services\Admin\AuditService;
use App\Services\Payments\PaymentProviderManager;
use App\Services\Payments\ProviderHealthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ProviderController extends Controller
{
    public function __construct(
        private readonly PaymentProviderManager $providers,
        private readonly AuditService $audit,
    ) {}

    public function index(): View
    {
        $definitions = config('payments.providers', []);
        $rows = PaymentProvider::query()->orderBy('priority')->get()->keyBy('slug');

        $providers = collect($definitions)->map(function (array $definition, string $slug) use ($rows): array {
            $row = $rows->get($slug);

            return [
                'slug' => $slug,
                'name' => $row?->name ?? ($definition['name'] ?? ucfirst($slug)),
                'definition' => $definition,
                'row' => $row,
                'configured' => $this->configuredKeys($definition),
            ];
        });

        return view('admin.providers.index', [
            'providers' => $providers,
            'health' => app(ProviderHealthService::class)->statuses(array_keys($definitions)),
            'capabilities' => ProviderCapability::cases(),
            'active' => $this->providers->activeSlug(),
            'routing' => [
                'active_payment_provider' => $this->providers->activeSlug(),
                'collection_provider' => SystemSetting::get('collection_provider'),
                'collection_provider_USD' => SystemSetting::get('collection_provider_USD'),
                'payout_provider' => SystemSetting::get('payout_provider'),
                'verification_provider' => SystemSetting::get('verification_provider'),
                'conversion_provider' => SystemSetting::get('conversion_provider'),
            ],
        ]);
    }

    public function update(Request $request, string $slug): RedirectResponse
    {
        $provider = PaymentProvider::query()->where('slug', $slug)->first();

        if ($provider === null) {
            return back()->withErrors(['provider' => 'Provider is not synchronised. Run the provider sync first.']);
        }

        $validated = $request->validate([
            'enabled' => ['nullable', 'boolean'],
            'mode' => ['required', 'in:sandbox,live'],
            'priority' => ['required', 'integer', 'min:0', 'max:100'],
            'supports_usd' => ['nullable', 'boolean'],
            'capabilities' => ['nullable', 'array'],
            'capabilities.*' => ['string', 'in:'.implode(',', array_column(ProviderCapability::cases(), 'value'))],
            'collection_currencies' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $before = $provider->toArray();
        $provider->update([
            'enabled' => $request->boolean('enabled'),
            'mode' => $validated['mode'],
            'priority' => $validated['priority'],
            'supports_usd' => $request->boolean('supports_usd'),
            'capabilities' => array_values($validated['capabilities'] ?? []),
            'collection_currencies' => collect(explode(',', strtoupper((string) ($validated['collection_currencies'] ?? ''))))
                ->map(fn (string $code): string => trim($code))
                ->filter(fn (string $code): bool => Currency::tryFrom($code) !== null)
                ->unique()
                ->values()
                ->all(),
            'notes' => $validated['notes'] ?? null,
        ]);

        $this->audit->log('provider.updated', 'Updated payment provider '.$provider->name.'.', $provider, [
            'before' => $before, 'after' => $provider->fresh()->toArray(),
        ]);

        return back()->with('success', 'Provider settings updated. Capabilities are enforced on every provider operation.');
    }

    public function activate(Request $request, string $slug): RedirectResponse
    {
        $request->validate(['target' => ['nullable', 'string']]);

        $target = (string) $request->input('target', 'active_payment_provider');
        $allowed = [
            'active_payment_provider', 'collection_provider', 'collection_provider_USD',
            'payout_provider', 'verification_provider', 'conversion_provider',
        ];

        abort_unless(in_array($target, $allowed, true), 422);

        SystemSetting::updateOrCreate(
            ['key' => $target],
            ['value' => $slug, 'type' => 'string', 'group' => 'providers', 'label' => str_replace('_', ' ', $target)],
        );

        $this->audit->log('provider.routing_changed', 'Changed '.$target.' to '.$slug.'.', null, ['target' => $target, 'provider' => $slug]);

        return back()->with('success', 'Provider routing updated.');
    }

    public function resetHealth(string $slug, ProviderHealthService $health): RedirectResponse
    {
        abort_unless(array_key_exists($slug, (array) config('payments.providers', [])), 404);

        $health->recordSuccess($slug);

        $this->audit->log('provider.health_reset', 'Cleared the circuit-breaker state for '.$slug.'.', null, [
            'provider' => $slug,
        ]);

        return back()->with('success', 'Provider health state cleared. The next call will probe the provider again.');
    }

    /**
     * @param  array<string, mixed>  $definition
     * @return array<int, array{key: string, configured: bool, source: string}>
     */
    private function configuredKeys(array $definition): array
    {
        $keys = ['secret_key', 'api_key', 'webhook_secret', 'contract_code', 'business_id', 'source_account_number'];
        $result = [];

        foreach ($keys as $key) {
            if (! array_key_exists($key, $definition)) {
                continue;
            }

            $result[] = [
                'key' => $key,
                'configured' => filled($definition[$key]),
                'source' => 'environment',
            ];
        }

        return $result;
    }
}
