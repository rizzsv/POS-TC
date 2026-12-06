<?php

namespace App\Http\Requests\Purchases;

use App\Models\Account;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Pencatatan pembelian satu langkah (FT-05).
 *
 * Otorisasi memakai `purchases.manage` — permission yang secara eksplisit
 * disetujui Project Owner sebagai pengecualian terhadap penguncian RBAC
 * Handbook v2.0, karena tidak ada permission lama yang secara semantik sah
 * untuk membuat transaksi pembelian.
 *
 * Seluruh nilai uang divalidasi bentuknya di sini; perhitungan tetap dilakukan
 * service dengan decimal, bukan di FormRequest.
 */
class StorePurchaseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('purchases.manage') === true;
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
            'supplier_id' => [
                'required',
                'uuid',
                Rule::exists('suppliers', 'id')
                    ->where('business_id', $actor->business_id)
                    ->whereNull('deleted_at'),
            ],
            'account_id' => [
                'required',
                'uuid',
                Rule::exists('accounts', 'id')
                    ->where('business_id', $actor->business_id)
                    ->whereNull('deleted_at'),
            ],
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'shipping_cost' => ['sometimes', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_unit_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'gt:0'],
        ];
    }

    /**
     * Batas presisi kolom: kuantitas numeric(20,6), nilai uang numeric(20,4).
     *
     * `numeric` Laravel menerima eksponen dan desimal berlebih; keduanya harus
     * ditolak di sini agar pengguna menerima 422, bukan pembulatan diam-diam
     * atau overflow dari database.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $this->assertScale($validator, 'shipping_cost', $this->input('shipping_cost'), 4);

            foreach ((array) $this->input('lines', []) as $index => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $this->assertScale($validator, "lines.{$index}.quantity", $line['quantity'] ?? null, 6);
                $this->assertScale($validator, "lines.{$index}.unit_price", $line['unit_price'] ?? null, 4);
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

    public function location(): Location
    {
        return Location::query()->findOrFail($this->string('location_id')->value());
    }

    public function supplier(): Supplier
    {
        return Supplier::query()->findOrFail($this->string('supplier_id')->value());
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->string('account_id')->value());
    }

    /**
     * @return array<int, array{product_unit_id: string, quantity: string, unit_price: string}>
     */
    public function lines(): array
    {
        return array_map(static fn (array $line): array => [
            'product_unit_id' => (string) ($line['product_unit_id'] ?? ''),
            'quantity' => (string) ($line['quantity'] ?? ''),
            'unit_price' => (string) ($line['unit_price'] ?? ''),
        ], $this->validated()['lines']);
    }
}
