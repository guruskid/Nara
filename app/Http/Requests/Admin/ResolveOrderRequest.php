<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

class ResolveOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user('admin')?->canManageMoney() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'decision' => ['required', 'string', 'in:accept,refund,hold'],
            'note' => ['required', 'string', 'min:10', 'max:1000'],
            'allow_partial' => ['nullable', 'boolean'],
            'refund_amount' => ['nullable', 'string', 'regex:/^\d{1,15}(\.\d{1,2})?$/'],
        ];
    }
}
