<?php

namespace App\Http\Requests\Products;

use Illuminate\Foundation\Http\FormRequest;

class StoreProductUnitRequest extends FormRequest
{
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
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'unit_id' => ['required', 'uuid'],
            'conversion_factor' => ['required', 'integer', 'min:2'],
            'purchase_price' => ['sometimes', 'numeric', 'min:0'],
            'sale_price' => ['sometimes', 'numeric', 'min:0'],
        ];
    }
}
