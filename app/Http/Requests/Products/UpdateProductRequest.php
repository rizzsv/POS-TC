<?php

namespace App\Http\Requests\Products;

use App\Http\Requests\Products\Concerns\ValidatesMoneyAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProductRequest extends FormRequest
{
    use ValidatesMoneyAmount;

    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.update') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'sku' => ['sometimes', 'string', 'max:80'],
            'name' => ['sometimes', 'string', 'max:200'],
            'description' => ['nullable', 'string'],
            'category_id' => ['nullable', 'uuid'],
            'minimum_stock' => ['sometimes', 'numeric', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'purchase_price' => $this->moneyRules(),
            'sale_price' => $this->moneyRules(),
        ];
    }

    /**
     * Pemeriksaan presisi dan skala harga (lihat ValidatesMoneyAmount).
     */
    public function withValidator(Validator $validator): void
    {
        $this->validateMoneyPresence($validator, 'purchase_price', 'sale_price');
    }
}
