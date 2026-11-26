<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class CommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->canManageSettings() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'collection_currency' => ['nullable', 'string', 'in:NGN,USD,GBP,EUR'],
            'settlement_currency' => ['required', 'string', 'in:NGN,USD,GBP,EUR'],
            'type' => ['required', 'string', 'in:percentage,fixed,percentage_plus_fixed'],
            'percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'fixed_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'minimum_commission' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'maximum_commission' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
            'provider_fee_percentage' => ['required', 'numeric', 'min:0', 'max:100'],
            'priority' => ['required', 'integer', 'min:0', 'max:1000'],
            'active' => ['nullable', 'boolean'],
        ];
    }
}
