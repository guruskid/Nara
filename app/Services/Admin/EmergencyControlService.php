<?php

namespace App\Services\Admin;

use App\Models\AdminUser;
use App\Models\EmergencyControl;

final class EmergencyControlService
{
    public const CONTROLS = [
        'pause_new_orders' => 'Pause new payment requests',
        'pause_settlements' => 'Pause automatic settlements',
        'pause_payouts' => 'Pause provider payouts',
        'pause_currency_NGN' => 'Pause NGN collections',
        'pause_currency_USD' => 'Pause USD collections',
        'pause_currency_GHS' => 'Pause GHS collections',
        'pause_currency_KES' => 'Pause KES collections',
        'pause_currency_ZAR' => 'Pause ZAR collections',
        'pause_currency_XOF' => 'Pause XOF collections',
        'pause_currency_XAF' => 'Pause XAF collections',
    ];

    public function __construct(private readonly AuditService $audit) {}

    public function enabled(string $key): bool
    {
        return (bool) EmergencyControl::query()->where('key', $key)->value('enabled');
    }

    public function set(string $key, bool $enabled, AdminUser $admin, string $reason): EmergencyControl
    {
        if (! array_key_exists($key, self::CONTROLS)) {
            throw new \InvalidArgumentException('Unknown emergency control.');
        }

        $control = EmergencyControl::query()->updateOrCreate(
            ['key' => $key],
            [
                'enabled' => $enabled,
                'reason' => $reason,
                'updated_by_admin_id' => $admin->id,
            ],
        );

        $this->audit->log('emergency.control_updated', ($enabled ? 'Enabled' : 'Disabled').' '.$key.'.', $control, [
            'reason' => $reason,
        ]);

        return $control;
    }
}
