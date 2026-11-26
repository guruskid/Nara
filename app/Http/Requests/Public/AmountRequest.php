<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class AmountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'expiry_minutes' => ['required', 'integer'],
            'settlement_currency' => ['nullable', 'string', 'in:NGN'],
        ];
    }
}
