<?php

namespace App\Http\Requests\Public;

use App\Enums\Currency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SelectCurrencyRequest extends FormRequest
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
        ];
    }
}
