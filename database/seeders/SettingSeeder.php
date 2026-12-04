<?php

namespace Database\Seeders;

use App\Models\SystemSetting;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        $settings = [
            ['key' => 'active_payment_provider', 'value' => config('payments.default', 'sandbox'), 'type' => 'string', 'group' => 'providers', 'label' => 'Default payment provider'],
            ['key' => 'collection_provider', 'value' => '', 'type' => 'string', 'group' => 'providers', 'label' => 'NGN collection provider'],
            ['key' => 'collection_provider_USD', 'value' => '', 'type' => 'string', 'group' => 'providers', 'label' => 'USD collection provider'],
            ['key' => 'payout_provider', 'value' => '', 'type' => 'string', 'group' => 'providers', 'label' => 'Payout provider'],
            ['key' => 'verification_provider', 'value' => '', 'type' => 'string', 'group' => 'providers', 'label' => 'Bank verification provider'],
            ['key' => 'conversion_provider', 'value' => '', 'type' => 'string', 'group' => 'providers', 'label' => 'FX conversion provider'],
            ['key' => 'enabled_collection_currencies', 'value' => (array) config('nara.collection_currencies', ['NGN']), 'type' => 'array', 'group' => 'limits', 'label' => 'Enabled collection currencies'],
            ['key' => 'african_collections_enabled', 'value' => (bool) env('NARA_AFRICAN_COLLECTIONS_ENABLED', true), 'type' => 'boolean', 'group' => 'general', 'label' => 'Enable African collection currencies'],
            ['key' => 'usd_collections_enabled', 'value' => (bool) env('NARA_USD_COLLECTIONS_ENABLED', false), 'type' => 'boolean', 'group' => 'general', 'label' => 'Enable USD collections'],
            ['key' => 'maintenance_mode', 'value' => false, 'type' => 'boolean', 'group' => 'general', 'label' => 'Pause new payment requests'],
            ['key' => 'coming_soon_enabled', 'value' => false, 'type' => 'boolean', 'group' => 'general', 'label' => 'Launch lockdown (coming soon for everyone)'],
            ['key' => 'expiry_options_minutes', 'value' => array_keys(config('nara.expiry_options', [15 => '', 30 => '', 60 => '', 360 => '', 1440 => ''])), 'type' => 'array', 'group' => 'expiry', 'label' => 'Allowed expiry options'],
            ['key' => 'default_expiry_minutes', 'value' => (int) config('nara.default_expiry_minutes', 60), 'type' => 'integer', 'group' => 'expiry', 'label' => 'Default expiry minutes'],
            ['key' => 'expired_order_grace_minutes', 'value' => (int) config('nara.expiry.archive_grace_minutes', 10080), 'type' => 'integer', 'group' => 'expiry', 'label' => 'Grace minutes before archiving an expired request'],
            ['key' => 'keep_alive_options_hours', 'value' => (array) config('nara.expiry.keep_alive_hours', [24, 72, 168]), 'type' => 'array', 'group' => 'expiry', 'label' => 'Keep-alive durations (hours)'],
            ['key' => 'max_extension_days', 'value' => (int) config('nara.expiry.max_extension_days', 30), 'type' => 'integer', 'group' => 'expiry', 'label' => 'Maximum keep-alive horizon (days from today)'],
            ['key' => 'max_extensions', 'value' => (int) config('nara.expiry.max_extensions', 4), 'type' => 'integer', 'group' => 'expiry', 'label' => 'Maximum keep-alive extensions per request'],
            ['key' => 'min_amount_NGN_minor', 'value' => (int) config('nara.limits.NGN.min_minor', 10000), 'type' => 'integer', 'group' => 'limits', 'label' => 'NGN minimum (kobo)'],
            ['key' => 'max_amount_NGN_minor', 'value' => (int) config('nara.limits.NGN.max_minor', 5000000000), 'type' => 'integer', 'group' => 'limits', 'label' => 'NGN maximum (kobo)'],
            ['key' => 'min_amount_USD_minor', 'value' => (int) config('nara.limits.USD.min_minor', 500), 'type' => 'integer', 'group' => 'limits', 'label' => 'USD minimum (cents)'],
            ['key' => 'max_amount_USD_minor', 'value' => (int) config('nara.limits.USD.max_minor', 1000000), 'type' => 'integer', 'group' => 'limits', 'label' => 'USD maximum (cents)'],
            ['key' => 'min_amount_AFRICA_minor', 'value' => (int) config('nara.limits.AFRICA.min_minor', 1000), 'type' => 'integer', 'group' => 'limits', 'label' => 'African currencies default minimum (minor)'],
            ['key' => 'max_amount_AFRICA_minor', 'value' => (int) config('nara.limits.AFRICA.max_minor', 5000000000), 'type' => 'integer', 'group' => 'limits', 'label' => 'African currencies default maximum (minor)'],
            ['key' => 'support_email', 'value' => config('nara.brand.support_email'), 'type' => 'string', 'group' => 'general', 'label' => 'Support email'],
            ['key' => 'support_phone', 'value' => config('nara.brand.support_phone'), 'type' => 'string', 'group' => 'general', 'label' => 'Support phone'],
            ['key' => 'email_notifications_enabled', 'value' => true, 'type' => 'boolean', 'group' => 'notifications', 'label' => 'Email notifications'],
            ['key' => 'sms_notifications_enabled', 'value' => (bool) config('nara.notifications.sms_enabled', false), 'type' => 'boolean', 'group' => 'notifications', 'label' => 'SMS notifications'],
            ['key' => 'whatsapp_notifications_enabled', 'value' => (bool) config('nara.notifications.whatsapp_enabled', false), 'type' => 'boolean', 'group' => 'notifications', 'label' => 'WhatsApp notifications'],
            ['key' => 'manual_review_threshold_minor', 'value' => (int) config('nara.compliance.manual_review_threshold', 200000000), 'type' => 'integer', 'group' => 'risk', 'label' => 'Manual review threshold (NGN minor)'],
            ['key' => 'beneficiary_kyc_threshold_NGN_minor', 'value' => (int) config('compliance.beneficiary_kyc.thresholds_minor.NGN', 5000000), 'type' => 'integer', 'group' => 'risk', 'label' => 'Beneficiary KYC threshold NGN (kobo)'],
            ['key' => 'beneficiary_kyc_threshold_USD_minor', 'value' => (int) config('compliance.beneficiary_kyc.thresholds_minor.USD', 50000), 'type' => 'integer', 'group' => 'risk', 'label' => 'Beneficiary KYC threshold USD (cents)'],
            ['key' => 'beneficiary_kyc_mandatory', 'value' => (bool) config('compliance.beneficiary_kyc.mandatory', false), 'type' => 'boolean', 'group' => 'risk', 'label' => 'Require beneficiary KYC regardless of amount'],
            ['key' => 'beneficiary_kyc_token_expiry_hours', 'value' => (int) config('compliance.beneficiary_kyc.token_expiry_hours', 72), 'type' => 'integer', 'group' => 'risk', 'label' => 'KYC invitation expiry hours'],
            ['key' => 'beneficiary_kyc_max_attempts', 'value' => (int) config('compliance.beneficiary_kyc.max_attempts', 5), 'type' => 'integer', 'group' => 'risk', 'label' => 'Maximum KYC attempts'],
            ['key' => 'beneficiary_kyc_reverification_days', 'value' => (int) config('compliance.beneficiary_kyc.reverification_days', 365), 'type' => 'integer', 'group' => 'risk', 'label' => 'Beneficiary reverification days'],
            ['key' => 'settlement_auto_release_enabled', 'value' => (bool) config('compliance.beneficiary_kyc.auto_release', true), 'type' => 'boolean', 'group' => 'risk', 'label' => 'Allow automatic settlement after checks'],
        ];

        foreach ($settings as $setting) {
            SystemSetting::updateOrCreate(
                ['key' => $setting['key']],
                $setting + ['is_public' => false],
            );
        }
    }
}
