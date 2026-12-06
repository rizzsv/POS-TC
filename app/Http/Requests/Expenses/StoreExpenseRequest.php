<?php

namespace App\Http\Requests\Expenses;

use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Pencatatan biaya operasional (FT-15).
 *
 * Tanggal pembayaran tidak boleh melewati hari ini, dibandingkan dalam zona
 * waktu business aktor — bukan UTC. Backdate diizinkan tanpa batas.
 */
class StoreExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasPermission('expenses.manage') === true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        /** @var User $actor */
        $actor = $this->user();

        return [
            'expense_category_id' => [
                'required',
                'uuid',
                Rule::exists('expense_categories', 'id')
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
            'paid_at' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['required', 'string', 'max:1000'],
            'idempotency_key' => ['required', 'string', 'max:120'],
        ];
    }

    /**
     * Presisi `numeric(20,4)` untuk nominal, dan larangan tanggal masa depan.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $raw = $this->input('amount');

            if ($raw !== null && $raw !== '') {
                $text = trim((string) $raw);

                if (stripos($text, 'e') !== false) {
                    $validator->errors()->add('amount', 'The amount field is too large.');
                } else {
                    $dot = strpos($text, '.');

                    if ($dot !== false && strlen(rtrim(substr($text, $dot + 1), '0')) > 4) {
                        $validator->errors()->add('amount', 'The amount field must have at most 4 decimal places.');
                    }
                }
            }

            /** @var User|null $actor */
            $actor = $this->user();
            $paidAt = $this->input('paid_at');

            if ($actor === null || ! is_string($paidAt) || $paidAt === '') {
                return;
            }

            $timezone = $actor->business?->timezone ?: 'Asia/Jakarta';

            if ($paidAt > now($timezone)->toDateString()) {
                $validator->errors()->add('paid_at', 'Tanggal pembayaran tidak boleh melewati hari ini.');
            }
        });
    }

    public function category(): ExpenseCategory
    {
        return ExpenseCategory::query()->findOrFail($this->string('expense_category_id')->value());
    }

    public function account(): Account
    {
        return Account::query()->findOrFail($this->string('account_id')->value());
    }
}
