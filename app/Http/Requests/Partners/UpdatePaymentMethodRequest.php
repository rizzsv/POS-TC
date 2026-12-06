<?php

namespace App\Http\Requests\Partners;

use Illuminate\Foundation\Http\FormRequest;

class UpdatePaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('payment_methods.manage') === true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'code' => ['sometimes', 'string', 'max:40'],
            'name' => ['sometimes', 'string', 'max:100'],
            'method_type' => ['sometimes', 'string', 'in:cash,bank_transfer,qris_manual,other'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
