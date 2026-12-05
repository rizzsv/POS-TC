<?php

namespace App\Http\Requests\Products\Concerns;

use Illuminate\Validation\Validator;

/**
 * Aturan validasi harga uang pada `product_units` (FT-04).
 *
 * Kolom `sale_price` dan `purchase_price` bertipe `numeric(20,4)`:
 * 16 digit di kiri koma, 4 di kanan. Laravel `numeric` saja tidak cukup:
 *
 * 1. `1e30` lolos `numeric` lalu ditolak database sebagai overflow → respons
 *    500, bukan 422. Presisi diperiksa di sini supaya pengguna menerima
 *    pesan validasi, bukan error server.
 * 2. `123.45678` lolos `numeric` dan disimpan sebagai `123.4568` — pembulatan
 *    diam-diam yang dilarang Handbook v2.0 §11. Nilai dengan lebih dari 4
 *    desimal ditolak, bukan dibulatkan.
 *
 * Angka dikirim sebagai string oleh browser, jadi pemeriksaan dilakukan
 * pada representasi desimalnya, bukan lewat float: mengubah ke float lebih
 * dulu akan kehilangan digit dan menyamarkan pelanggaran presisi.
 */
trait ValidatesMoneyAmount
{
    /**
     * Presisi skala `numeric(20,4)`.
     */
    private const SCALE = 4;

    /**
     * Jumlah digit maksimum di kiri koma: 20 - 4.
     */
    private const PRECISION = 16;

    /**
     * Aturan minimum harga uang.
     *
     * @return array<int, string>
     */
    protected function moneyRules(): array
    {
        return ['sometimes', 'numeric', 'min:0'];
    }

    /**
     * Mendaftarkan pemeriksaan presisi untuk kolom harga yang dikirim.
     *
     * Dipanggil dari `withValidator()` pada setiap FormRequest harga.
     */
    protected function validateMoneyPresence(Validator $validator, string ...$fields): void
    {
        $validator->after(function (Validator $validator) use ($fields): void {
            foreach ($fields as $field) {
                if (! $validator->getData() || ! array_key_exists($field, $validator->getData())) {
                    continue;
                }

                $raw = trim((string) $validator->getData()[$field]);

                // Nilai kosong / null ditangani `numeric`; jangan dobel pesan.
                if ($raw === '') {
                    continue;
                }

                if ($this->exceedsScale($raw)) {
                    $validator->errors()->add(
                        $field,
                        "The {$field} field must have at most ".self::SCALE.' decimal places.',
                    );

                    continue;
                }

                if ($this->exceedsPrecision($raw)) {
                    $validator->errors()->add(
                        $field,
                        "The {$field} field is too large for the price precision.",
                    );
                }
            }
        });
    }

    private function exceedsScale(string $raw): bool
    {
        $dot = strpos($raw, '.');

        if ($dot === false) {
            return false;
        }

        $fraction = rtrim(substr($raw, $dot + 1), '0');

        return strlen($fraction) > self::SCALE;
    }

    private function exceedsPrecision(string $raw): bool
    {
        // Eksponen (`1e30`) selalu terlalu besar untuk skala kolom.
        if (stripos($raw, 'e') !== false) {
            return true;
        }

        $integer = ltrim(explode('.', $raw)[0], '+-0');

        return strlen($integer) > self::PRECISION;
    }
}
