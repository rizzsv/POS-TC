<?php

namespace App\Http\Requests\Import;

use App\Models\User;
use App\Services\Import\ProductImportService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Unggah file impor master barang (FT-19).
 *
 * Validasi file di sini hanya lapis pertama yang murah: ada/tidaknya file,
 * ukuran, dan ekstensi. **MIME dan ekstensi dari klien tidak dipercaya** —
 * penentu sesungguhnya ada di parser, yang membaca byte file dan menolak
 * encoding maupun struktur yang tidak sesuai. File dengan ekstensi `.csv`
 * tetapi berisi data lain tetap gagal di parser, bukan lolos di sini.
 */
class StoreProductImportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.create') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'extensions:csv',
                'max:'.(ProductImportService::MAX_BYTES / 1024),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file CSV terlebih dahulu.',
            'file.extensions' => 'Hanya file berekstensi .csv yang diizinkan.',
            'file.max' => 'Ukuran file melebihi batas '.(ProductImportService::MAX_BYTES / 1024 / 1024).' MB.',
        ];
    }

    public function actor(): User
    {
        /** @var User $user */
        $user = $this->user();

        return $user;
    }
}
