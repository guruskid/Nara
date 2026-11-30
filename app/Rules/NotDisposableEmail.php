<?php

namespace App\Rules;

use App\Services\Risk\EmailDomainIntelligenceService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class NotDisposableEmail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if (app(EmailDomainIntelligenceService::class)->isDisposableEmail($value)) {
            $fail('Temporary or disposable email addresses are not allowed. Please use a permanent email address.');
        }
    }
}
