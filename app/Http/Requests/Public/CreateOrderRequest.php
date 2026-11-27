<?php

namespace App\Http\Requests\Public;

use App\Rules\Turnstile;
use Illuminate\Foundation\Http\FormRequest;

class CreateOrderRequest extends FormRequest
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
            'terms_accepted' => ['accepted'],
            'cf-turnstile-response' => Turnstile::rules(),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'terms_accepted.accepted' => 'Please accept the terms and privacy policy to create this payment request.',
        ];
    }
}
