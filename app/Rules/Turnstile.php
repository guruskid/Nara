<?php

namespace App\Rules;

use App\Services\Security\TurnstileService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

class Turnstile implements ValidationRule
{
    /**
     * @return array<int, mixed>
     */
    public static function rules(): array
    {
        return [
            Rule::requiredIf(fn (): bool => app(TurnstileService::class)->enabled()),
            new self,
        ];
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! app(TurnstileService::class)->verify(is_string($value) ? $value : null, request()->ip())) {
            $fail('Please complete the security check and try again.');
        }
    }
}
