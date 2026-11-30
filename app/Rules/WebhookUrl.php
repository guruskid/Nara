<?php

namespace App\Rules;

use App\Services\Api\ApiWebhookService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class WebhookUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || ! app(ApiWebhookService::class)->isDeliverableUrl($value)) {
            $fail('The webhook URL must be a publicly reachable HTTPS endpoint.');
        }
    }
}
