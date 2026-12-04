<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use App\Models\SettingChangeRequest;
use App\Services\Admin\AuditService;
use App\Services\Admin\SettingChangeService;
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
        private readonly SettingChangeService $settingChanges,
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
            'pendingChanges' => SettingChangeRequest::query()->where('status', 'pending')->count(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $definitions = collect($this->definitions())->keyBy('key');
        $submitted = (array) $request->input('settings', []);
        $changes = [];
        $requester = auth('admin')->user();

        foreach ($definitions as $key => $definition) {
            if (! array_key_exists($key, $submitted)) {
                continue;
            }

            $old = $this->settings->get($key, $definition['default'] ?? null);
            $raw = $submitted[$key] ?? null;
            $value = match ($definition['type']) {
                'boolean' => (bool) ($submitted[$key] ?? false),
                'integer' => (int) ($raw ?? $definition['default'] ?? 0),
                'array' => in_array($key, ['expiry_options_minutes', 'keep_alive_options_hours'], true)
                    ? collect(explode(',', (string) $raw))
                        ->map(fn ($item) => (int) trim($item))
                        ->filter(fn ($item) => $key === 'expiry_options_minutes' ? $item >= 5 : $item >= 1)
                        ->unique()
                        ->values()
                        ->all()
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
                $changes[$key] = [
                    'old' => $old,
                    'new' => $value,
                    'type' => $definition['type'],
                    'group' => $definition['group'],
                    'label' => $definition['label'],
                    'description' => $definition['description'] ?? null,
                    'public' => $definition['public'] ?? false,
                ];
            }
        }

        if ($changes === []) {
            return back()->with('success', 'No settings changed.');
        }

        $sensitive = $this->settingChanges->sensitiveChanges($changes);
        $normal = array_diff_key($changes, $sensitive);

        if ($sensitive !== []) {
            $this->settingChanges->validateFloors($sensitive);
        }

        if ($normal !== []) {
            $this->settingChanges->apply($normal, $requester, 'admin', 'Direct settings update');
        }

        if ($sensitive !== []) {
            $this->settingChanges->request($sensitive, $requester);
        }

        $this->audit->log('settings.updated', 'Submitted system settings update.', null, [
            'keys' => array_keys($changes),
            'sensitive_pending' => array_keys($sensitive),
        ]);

        if ($sensitive !== []) {
            return back()->with('success', 'Settings saved. Sensitive KYC/risk changes are pending approval by a different administrator.');
        }

        return back()->with('success', 'Settings saved. Public limits and provider routing are now active.');
    }

    /**
     * @return array<int, array{key: string, label: string, group: string, type: string, description?: string, default?: mixed, public?: bool, options?: array<string, string>}>
     */
    private function definitions(): array
    {
        return [
            ['key' => 'support_email', 'label' => 'Support email', 'group' => 'general', 'type' => 'string', 'default' => config('nara.brand.support_email')],
            ['key' => 'support_phone', 'label' => 'Support phone', 'group' => 'general', 'type' => 'string', 'default' => ''],
            ['key' => 'maintenance_mode', 'label' => 'Pause new payment requests', 'group' => 'general', 'type' => 'boolean', 'default' => false],
            ['key' => 'coming_soon_enabled', 'label' => 'Launch lockdown (coming soon for everyone)', 'group' => 'general', 'type' => 'boolean', 'default' => false, 'description' => 'Renders the coming-soon page in place on all public pages, payment links and the developer portal, and returns 503 for APIs. Admin, webhooks and health checks remain available.'],
            ['key' => 'announcement_enabled', 'label' => 'Show announcement splash modal', 'group' => 'announcement', 'type' => 'boolean', 'default' => false, 'description' => 'Shows a one-time pop-up to public visitors until they dismiss it. Editing the content shows it again to everyone.'],
            ['key' => 'announcement_eyebrow', 'label' => 'Eyebrow / label', 'group' => 'announcement', 'type' => 'string', 'default' => 'NARA update', 'description' => 'Small label above the headline, for example “New feature” or “Service update”.'],
            ['key' => 'announcement_title', 'label' => 'Headline', 'group' => 'announcement', 'type' => 'string', 'default' => '', 'description' => 'The large title in the modal. Required to display the modal.'],
            ['key' => 'announcement_body', 'label' => 'Message', 'group' => 'announcement', 'type' => 'text', 'default' => '', 'description' => 'Plain text. Each new line becomes a paragraph. Keep it short and useful.'],
            ['key' => 'announcement_cta_label', 'label' => 'Button label', 'group' => 'announcement', 'type' => 'string', 'default' => '', 'description' => 'Optional. Shown only when a button URL is also set.'],
            ['key' => 'announcement_cta_url', 'label' => 'Button URL', 'group' => 'announcement', 'type' => 'string', 'default' => '', 'description' => 'Optional. Use a site path like /pricing or a full https:// link. Unsafe URLs are ignored.'],
            ['key' => 'announcement_tone', 'label' => 'Accent tone', 'group' => 'announcement', 'type' => 'select', 'default' => 'info', 'options' => ['info' => 'Brand green', 'success' => 'Success', 'warning' => 'Warning', 'critical' => 'Critical'], 'description' => 'Controls the colour accent and icon of the modal.'],
            ['key' => 'usd_collections_enabled', 'label' => 'Enable USD collections', 'group' => 'general', 'type' => 'boolean', 'default' => false, 'description' => 'Only enable after the provider approves the USD corridor.'],
            ['key' => 'african_collections_enabled', 'label' => 'Enable African collection currencies', 'group' => 'general', 'type' => 'boolean', 'default' => true, 'description' => 'Enables all non-NGN African currencies in the enabled list when the provider supports them.'],
            ['key' => 'enabled_collection_currencies', 'label' => 'Enabled collection currencies (ISO codes)', 'group' => 'general', 'type' => 'array', 'default' => ['NGN'], 'description' => 'Comma-separated ISO codes. Provider support is checked independently.'],
            ['key' => 'min_amount_NGN_minor', 'label' => 'NGN minimum (kobo)', 'group' => 'limits', 'type' => 'integer', 'default' => 10000],
            ['key' => 'max_amount_NGN_minor', 'label' => 'NGN maximum (kobo)', 'group' => 'limits', 'type' => 'integer', 'default' => 5000000000],
            ['key' => 'min_amount_USD_minor', 'label' => 'USD minimum (cents)', 'group' => 'limits', 'type' => 'integer', 'default' => 500],
            ['key' => 'max_amount_USD_minor', 'label' => 'USD maximum (cents)', 'group' => 'limits', 'type' => 'integer', 'default' => 1000000],
            ['key' => 'default_expiry_minutes', 'label' => 'Default expiry minutes', 'group' => 'expiry', 'type' => 'integer', 'default' => 60],
            ['key' => 'expiry_options_minutes', 'label' => 'Allowed expiry options (minutes, comma separated)', 'group' => 'expiry', 'type' => 'array', 'default' => [15, 30, 60, 360, 1440]],
            ['key' => 'expired_order_grace_minutes', 'label' => 'Grace minutes before archiving an expired request', 'group' => 'expiry', 'type' => 'integer', 'default' => 10080, 'description' => 'After an unpaid request expires, the creator receives a keep-alive email. If no action is taken within this grace period, the request is archived and its account stays closed. Use 20 for a 20-minute window.'],
            ['key' => 'keep_alive_options_hours', 'label' => 'Keep-alive durations (hours, comma separated)', 'group' => 'expiry', 'type' => 'array', 'default' => [24, 72, 168], 'description' => 'Durations the creator may choose when approving a keep-alive.'],
            ['key' => 'max_extension_days', 'label' => 'Maximum keep-alive horizon (days from today)', 'group' => 'expiry', 'type' => 'integer', 'default' => 30, 'description' => 'No extension may push the expiry beyond this many days from today.'],
            ['key' => 'max_extensions', 'label' => 'Maximum keep-alive extensions per request', 'group' => 'expiry', 'type' => 'integer', 'default' => 4, 'description' => 'After this many extensions, the creator must create a new request.'],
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
            ['key' => 'beneficiary_kyc_threshold_NGN_minor', 'label' => 'Beneficiary KYC threshold — NGN (kobo)', 'group' => 'risk', 'type' => 'integer', 'default' => 5000000],
            ['key' => 'beneficiary_kyc_threshold_USD_minor', 'label' => 'Beneficiary KYC threshold — USD (cents)', 'group' => 'risk', 'type' => 'integer', 'default' => 50000],
            ['key' => 'beneficiary_kyc_mandatory', 'label' => 'Require beneficiary KYC regardless of amount', 'group' => 'risk', 'type' => 'boolean', 'default' => false],
            ['key' => 'beneficiary_kyc_token_expiry_hours', 'label' => 'KYC invitation expiry (hours)', 'group' => 'risk', 'type' => 'integer', 'default' => 72],
            ['key' => 'beneficiary_kyc_max_attempts', 'label' => 'Maximum KYC attempts', 'group' => 'risk', 'type' => 'integer', 'default' => 5],
            ['key' => 'beneficiary_kyc_reverification_days', 'label' => 'Beneficiary reverification interval (days)', 'group' => 'risk', 'type' => 'integer', 'default' => 365],
            ['key' => 'settlement_auto_release_enabled', 'label' => 'Allow automatic settlement after checks', 'group' => 'risk', 'type' => 'boolean', 'default' => true],
        ];
    }
}
