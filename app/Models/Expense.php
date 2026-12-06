<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pengeluaran operasional yang sudah dibayar (FT-15).
 *
 * Satu baris mewakili satu kejadian: biaya tercatat dan kas keluar dari akun
 * yang dipilih, keduanya dalam satu transaksi database. Tabel ini tidak
 * menyimpan saldo — saldo akun selalu diturunkan dari `cash_movements`.
 *
 * @property string $amount Nominal biaya yang dibayar (cast `decimal:4`).
 */
class Expense extends Model
{
    use HasUuids;

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'business_id',
        'expense_category_id',
        'account_id',
        'document_number',
        'paid_at',
        'amount',
        'description',
        'status',
        'idempotency_key',
        'payload_hash',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'paid_at' => 'date',
            'amount' => 'decimal:4',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
