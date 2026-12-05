<?php

namespace App\Http\Requests\Products;

use App\Http\Requests\Products\Concerns\ValidatesMoneyAmount;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreProductUnitRequest extends FormRequest
{
    use ValidatesMoneyAmount;

    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.update') === true;
    }

    /**
     * Faktor konversi wajib bilangan bulat lebih besar dari 1.
     *
     * `regex` menolak notasi desimal (0.5 / 1.5) sebelum sampai ke service,
     * sehingga pengguna mendapat pesan validasi pada field yang benar.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'uuid'],
            'conversion_factor' => ['required', 'integer', 'min:2'],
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
