<?php

namespace App\Http\Requests\Admin;

use App\Rules\Turnstile;
use Illuminate\Foundation\Http\FormRequest;

class AdminLoginRequest extends FormRequest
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
            'email' => ['required', 'email:rfc'],
            'password' => ['required', 'string'],
            'cf-turnstile-response' => Turnstile::rules(),
        ];
    }
}
