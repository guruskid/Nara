<?php

namespace App\Http\Requests\Public;

use Illuminate\Foundation\Http\FormRequest;

class VerifyBeneficiaryRequest extends FormRequest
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
            'bank_code' => ['required', 'string', 'max:20'],
            'account_number' => ['required', 'digits:10'],
            'creator_name' => ['required', 'string', 'max:120'],
            'creator_email' => ['required', 'email:rfc', 'max:190'],
            'creator_phone' => ['nullable', 'string', 'max:30'],
            'customer_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
