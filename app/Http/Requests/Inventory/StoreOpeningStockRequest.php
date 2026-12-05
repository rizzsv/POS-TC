<?php

namespace App\Http\Requests\Inventory;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Inisialisasi saldo awal persediaan (FT-07).
 *
 * Saldo awal hanya dimuat sekali sebelum operasional (Handbook v2.0 §6).
 * Request ini bukan menu adjustment: tidak ada jalur untuk mengubah saldo
 * yang sudah ada.
 *
 * Permission memakai `products.update` — permission lama yang semantiknya
 * mencakup perubahan data produk, dan tidak menambah kode permission baru
 * pada konfigurasi RBAC (Handbook §2 mengunci RBAC).
 */
class StoreOpeningStockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('products.update') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'location_id' => [
                'required',
                'uuid',
                Rule::exists('locations', 'id')
                    ->where('business_id', $actor->business_id)
                    ->whereNull('deleted_at'),
                Rule::in($actor->allowedLocationIds()),
            ],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'physical_date' => ['required', 'date_format:Y-m-d'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.product_id' => [
                'required',
                'uuid',
                Rule::exists('products', 'id')
                    ->where('business_id', $actor->business_id),
            ],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.inventory_value' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * Batas presisi kolom: kuantitas numeric(20,6), nilai numeric(20,4).
     *
     * `numeric` Laravel menerima `1e30` dan lebih dari 4 desimal; keduanya
     * harus ditolak di sini agar pengguna menerima 422, bukan error 500 dari
     * overflow database atau nilai yang dibulatkan diam-diam.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ((array) $this->input('lines', []) as $index => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $this->assertScale($validator, "lines.{$index}.quantity", $line['quantity'] ?? null, 6);
                $this->assertScale($validator, "lines.{$index}.inventory_value", $line['inventory_value'] ?? null, 4);
            }
        });
    }

    private function assertScale(Validator $validator, string $field, mixed $raw, int $scale): void
    {
        if ($raw === null || $raw === '') {
            return;
        }

        $text = trim((string) $raw);

        if (stripos($text, 'e') !== false) {
            $validator->errors()->add($field, "The {$field} field is too large.");

            return;
        }

        $dot = strpos($text, '.');

        if ($dot !== false && strlen(rtrim(substr($text, $dot + 1), '0')) > $scale) {
            $validator->errors()->add($field, "The {$field} field must have at most {$scale} decimal places.");
        }
    }

    /**
     * Lokasi yang diminta, sudah tervalidasi.
     */
    public function location(): Location
    {
        return Location::query()->findOrFail($this->string('location_id')->value());
    }

    /**
     * @return array<int, array{product_id: string, quantity: string, inventory_value: string, physical_date: string}>
     */
    public function lines(): array
    {
        $date = $this->string('physical_date')->value();

        return array_map(static fn (array $line): array => [
            'product_id' => (string) ($line['product_id'] ?? ''),
            'quantity' => (string) ($line['quantity'] ?? ''),
            'inventory_value' => (string) ($line['inventory_value'] ?? ''),
            'physical_date' => $date,
        ], $this->validated()['lines']);
    }
}
