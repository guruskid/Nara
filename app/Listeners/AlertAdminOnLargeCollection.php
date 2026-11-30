<?php

namespace App\Listeners;

use App\Enums\Currency;
use App\Events\PaymentReceived;
use App\Services\Admin\AdminAlertService;
use App\Services\SettingService;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;

class AlertAdminOnLargeCollection implements ShouldQueue
{
    public string $queue = 'notifications';

    public bool $afterCommit = true;

    public function __construct(
        private readonly AdminAlertService $alerts,
        private readonly SettingService $settings,
    ) {}

    public function handle(PaymentReceived $event): void
    {
        $collection = $event->collection;
        $threshold = $this->settings->int('manual_review_threshold_minor', (int) config('nara.compliance.manual_review_threshold', 200000000));

        if ($collection->currency->value !== 'NGN' || $collection->amount_minor < $threshold) {
            return;
        }

        $this->alerts->send('Large collection received', [
            'Order: '.$event->order->public_reference,
            'Amount: '.$collection->money()->format(),
            'Threshold: '.Money::fromMinor($threshold, Currency::NGN)->format(),
            'Provider: '.$collection->provider,
        ]);
    }
}
