<?php

namespace App\Http\Requests\Sales;

use App\Models\Location;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Checkout POS (FT-10).
 *
 * Otorisasi memakai `sales.manage` — permission yang belum ada, sehingga
 * request ini TIDAK didaftarkan sampai Owner memutuskan RBAC-nya. Lihat
 * laporan: gerbang otorisasi FT-10 masih menunggu keputusan.
 *
 * Seluruh nilai uang divalidasi bentuknya di sini; perhitungan tetap di
 * service dengan decimal.
 */
class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('sales.manage') === true;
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
            'transaction_date' => ['required', 'date_format:Y-m-d'],
            'idempotency_key' => ['required', 'string', 'max:120'],

            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_unit_id' => ['required', 'uuid'],
            'lines.*.quantity' => ['required', 'numeric', 'gt:0'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0'],

            'payments' => ['required', 'array', 'min:1', 'max:10'],
            'payments.*.payment_method_id' => ['required', 'uuid'],
            'payments.*.account_id' => ['required', 'uuid'],
            'payments.*.amount' => ['required', 'numeric', 'gt:0'],
            'payments.*.cash_received' => ['sometimes', 'nullable', 'numeric', 'min:0'],
        ];
    }

    /**
     * Batas presisi kolom: kuantitas numeric(20,6), uang numeric(20,4).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            foreach ((array) $this->input('lines', []) as $index => $line) {
                if (! is_array($line)) {
                    continue;
                }

                $this->assertScale($validator, "lines.{$index}.quantity", $line['quantity'] ?? null, 6);
                $this->assertScale($validator, "lines.{$index}.unit_price", $line['unit_price'] ?? null, 4);
            }

            foreach ((array) $this->input('payments', []) as $index => $payment) {
                if (! is_array($payment)) {
                    continue;
                }

                $this->assertScale($validator, "payments.{$index}.amount", $payment['amount'] ?? null, 4);
                $this->assertScale(
                    $validator,
                    "payments.{$index}.cash_received",
                    $payment['cash_received'] ?? null,
                    4,
                );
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

    /**
     * @return array<int, array{payment_method_id: string, account_id: string, amount: string, cash_received?: string}>
     */
    public function payments(): array
    {
        return array_map(static function (array $payment): array {
            $row = [
                'payment_method_id' => (string) ($payment['payment_method_id'] ?? ''),
                'account_id' => (string) ($payment['account_id'] ?? ''),
                'amount' => (string) ($payment['amount'] ?? ''),
            ];

            if (isset($payment['cash_received'])) {
                $row['cash_received'] = (string) $payment['cash_received'];
            }

            return $row;
        }, $this->validated()['payments']);
    }
}
