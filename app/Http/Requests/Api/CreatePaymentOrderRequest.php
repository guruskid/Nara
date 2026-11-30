<?php

namespace App\Http\Requests\Api;

use App\Enums\Currency;
use App\Rules\NotDisposableEmail;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CreatePaymentOrderRequest extends FormRequest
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
            'collection_currency' => ['required', 'string', Rule::in(array_column(Currency::cases(), 'value'))],
            'settlement_currency' => ['nullable', 'string', 'in:NGN'],
            'amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'expiry_minutes' => ['nullable', 'integer', 'min:5', 'max:10080'],
            'creator_name' => ['required', 'string', 'max:120'],
            'creator_email' => ['required', 'email:rfc', 'max:190', new NotDisposableEmail],
            'creator_phone' => ['nullable', 'string', 'max:30'],
            'customer_note' => ['nullable', 'string', 'max:500'],
            'bank_code' => ['required', 'string', 'max:20'],
            'account_number' => ['required', 'digits:10'],
            'terms_accepted' => ['accepted'],
        ];
    }
}
