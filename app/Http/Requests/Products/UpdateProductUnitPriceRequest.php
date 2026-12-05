<?php

namespace App\Http\Requests\Products;

use App\Http\Requests\Products\Concerns\ValidatesMoneyAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateProductUnitPriceRequest extends FormRequest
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
