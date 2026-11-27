<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use App\Models\SystemSetting;
use App\Services\Admin\AuditService;
use App\Services\Payments\PaymentProviderManager;
use App\Services\SettingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SettingsController extends Controller
{
    public function __construct(
        private readonly SettingService $settings,
        private readonly PaymentProviderManager $providers,
        private readonly AuditService $audit,
    ) {}

    public function index(): View
    {
        $definitions = $this->definitions();
        $values = [];

        foreach ($definitions as $definition) {
            $values[$definition['key']] = $this->settings->get($definition['key'], $definition['default'] ?? null);
        }

        return view('admin.settings.index', [
            'groups' => collect($definitions)->groupBy('group'),
            'values' => $values,
            'providers' => PaymentProvider::query()->orderBy('priority')->get(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $definitions = collect($this->definitions())->keyBy('key');
        $submitted = (array) $request->input('settings', []);
        $changes = [];

        foreach ($definitions as $key => $definition) {
            $old = $this->settings->get($key, $definition['default'] ?? null);
            $raw = $submitted[$key] ?? null;
            $value = match ($definition['type']) {
                'boolean' => (bool) ($submitted[$key] ?? false),
                'integer' => (int) ($raw ?? $definition['default'] ?? 0),
                'array' => $key === 'expiry_options_minutes'
                    ? collect(explode(',', (string) $raw))->map(fn ($item) => (int) trim($item))->filter(fn ($item) => $item >= 5)->values()->all()
                    : ($key === 'enabled_collection_currencies'
                        ? collect(explode(',', strtoupper((string) $raw)))->map(fn ($item) => trim($item))->filter(fn ($item) => Currency::tryFrom($item) !== null)->unique()->values()->all()
                        : collect(explode(',', (string) $raw))->map(fn ($item) => trim($item))->filter()->values()->all()),
                default => is_string($raw) ? trim($raw) : $raw,
            };

            if (in_array($key, ['active_payment_provider', 'collection_provider', 'collection_provider_USD', 'payout_provider', 'verification_provider', 'conversion_provider'], true) && filled($value)) {
                $exists = PaymentProvider::query()->where('slug', $value)->where('enabled', true)->exists()
                    || array_key_exists((string) $value, config('payments.providers', []));
                abort_unless($exists, 422, 'Selected provider is not configured.');
            }

            if ($old !== $value) {
                SystemSetting::updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $value,
                        'type' => $definition['type'],
                        'group' => $definition['group'],
                        'label' => $definition['label'],
                        'description' => $definition['description'] ?? null,
                        'is_public' => $definition['public'] ?? false,
                        'updated_by_admin_id' => auth('admin')->id(),
                    ],
                );
                $changes[$key] = ['old' => $old, 'new' => $value];
            }
        }

        if ($changes !== []) {
            $this->audit->log('settings.updated', 'Updated system settings.', null, ['changes' => $changes]);
        }

        return back()->with('success', 'Settings saved. Public limits and provider routing are now active.');
    }

    /**
     * @return array<int, array{key: string, label: string, group: string, type: string, description?: string, default?: mixed, public?: bool}>
     */
    private function definitions(): array
    {
        return [
            ['key' => 'support_email', 'label' => 'Support email', 'group' => 'general', 'type' => 'string', 'default' => config('nara.brand.support_email')],
            ['key' => 'support_phone', 'label' => 'Support phone', 'group' => 'general', 'type' => 'string', 'default' => ''],
            ['key' => 'maintenance_mode', 'label' => 'Pause new payment requests', 'group' => 'general', 'type' => 'boolean', 'default' => false],
            ['key' => 'coming_soon_enabled', 'label' => 'Launch lockdown (coming soon for everyone)', 'group' => 'general', 'type' => 'boolean', 'default' => false, 'description' => 'Renders the coming-soon page in place on all public pages, payment links and the developer portal, and returns 503 for APIs. Admin, webhooks and health checks remain available.'],
            ['key' => 'usd_collections_enabled', 'label' => 'Enable USD collections', 'group' => 'general', 'type' => 'boolean', 'default' => false, 'description' => 'Only enable after the provider approves the USD corridor.'],
            ['key' => 'african_collections_enabled', 'label' => 'Enable African collection currencies', 'group' => 'general', 'type' => 'boolean', 'default' => true, 'description' => 'Enables all non-NGN African currencies in the enabled list when the provider supports them.'],
            ['key' => 'enabled_collection_currencies', 'label' => 'Enabled collection currencies (ISO codes)', 'group' => 'general', 'type' => 'array', 'default' => ['NGN'], 'description' => 'Comma-separated ISO codes. Provider support is checked independently.'],
            ['key' => 'min_amount_NGN_minor', 'label' => 'NGN minimum (kobo)', 'group' => 'limits', 'type' => 'integer', 'default' => 10000],
            ['key' => 'max_amount_NGN_minor', 'label' => 'NGN maximum (kobo)', 'group' => 'limits', 'type' => 'integer', 'default' => 5000000000],
            ['key' => 'min_amount_USD_minor', 'label' => 'USD minimum (cents)', 'group' => 'limits', 'type' => 'integer', 'default' => 500],
            ['key' => 'max_amount_USD_minor', 'label' => 'USD maximum (cents)', 'group' => 'limits', 'type' => 'integer', 'default' => 1000000],
            ['key' => 'default_expiry_minutes', 'label' => 'Default expiry minutes', 'group' => 'expiry', 'type' => 'integer', 'default' => 60],
            ['key' => 'expiry_options_minutes', 'label' => 'Allowed expiry options (minutes, comma separated)', 'group' => 'expiry', 'type' => 'array', 'default' => [15, 30, 60, 360, 1440]],
            ['key' => 'active_payment_provider', 'label' => 'Default provider', 'group' => 'providers', 'type' => 'string', 'default' => 'sandbox'],
            ['key' => 'collection_provider', 'label' => 'NGN collection provider', 'group' => 'providers', 'type' => 'string', 'default' => ''],
            ['key' => 'collection_provider_USD', 'label' => 'USD collection provider', 'group' => 'providers', 'type' => 'string', 'default' => ''],
            ['key' => 'payout_provider', 'label' => 'Payout provider', 'group' => 'providers', 'type' => 'string', 'default' => ''],
            ['key' => 'verification_provider', 'label' => 'Bank verification provider', 'group' => 'providers', 'type' => 'string', 'default' => ''],
            ['key' => 'conversion_provider', 'label' => 'FX conversion provider', 'group' => 'providers', 'type' => 'string', 'default' => ''],
            ['key' => 'email_notifications_enabled', 'label' => 'Email notifications', 'group' => 'notifications', 'type' => 'boolean', 'default' => true],
            ['key' => 'sms_notifications_enabled', 'label' => 'SMS notifications', 'group' => 'notifications', 'type' => 'boolean', 'default' => false],
            ['key' => 'whatsapp_notifications_enabled', 'label' => 'WhatsApp notifications', 'group' => 'notifications', 'type' => 'boolean', 'default' => false],
            ['key' => 'manual_review_threshold_minor', 'label' => 'Manual review threshold (NGN minor)', 'group' => 'risk', 'type' => 'integer', 'default' => 200000000],
        ];
    }
}
