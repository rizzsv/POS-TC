<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master metode pembayaran per business (FT-03).
 *
 * `method_type` mengikuti Enum payment_method_type pada ERD:
 * cash, bank_transfer, qris_manual, other.
 *
 * Metode pembayaran tidak menyimpan saldo maupun terikat ke satu akun kas:
 * akun dicatat per pembayaran pada `payments.account_id` yang baru ada
 * bersama modul transaksi.
 */
class PaymentMethod extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const TYPE_CASH = 'cash';

    public const TYPE_BANK_TRANSFER = 'bank_transfer';

    public const TYPE_QRIS_MANUAL = 'qris_manual';

    public const TYPE_OTHER = 'other';

    /**
     * @var array<int, string>
     */
    public const TYPES = [
        self::TYPE_CASH,
        self::TYPE_BANK_TRANSFER,
        self::TYPE_QRIS_MANUAL,
        self::TYPE_OTHER,
    ];

    protected $fillable = [
        'business_id',
        'code',
        'name',
        'method_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
