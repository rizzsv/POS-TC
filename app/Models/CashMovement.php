<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mutasi kas/bank (fondasi minimal FT-05).
 *
 * Saldo akun **diturunkan** dari tabel ini, bukan disimpan di `accounts`.
 * Nilai masuk positif, keluar juga positif; `direction` yang menentukan tanda.
 * Itu sebabnya ledger ini dapat dijumlahkan tanpa menebak arti tanda.
 *
 * Append-only: database menolak UPDATE dan DELETE, sehingga koreksi harus
 * dicatat sebagai mutasi baru.
 */
class CashMovement extends Model
{
    use HasUuids;

    public const DIRECTION_INBOUND = 'inbound';

    public const DIRECTION_OUTBOUND = 'outbound';

    public const SOURCE_OPENING_BALANCE = 'opening_balance';

    public const SOURCE_PURCHASE = 'purchase';

    public const SOURCE_SALE = 'sale';

    public const SOURCE_EXPENSE = 'expense';

    /**
     * Seluruh tipe sumber mutasi kas yang sah.
     *
     * @var array<int, string>
     */
    public const SOURCES = [
        self::SOURCE_OPENING_BALANCE,
        self::SOURCE_PURCHASE,
        self::SOURCE_SALE,
        self::SOURCE_EXPENSE,
    ];

    protected $fillable = [
        'business_id',
        'account_id',
        'direction',
        'amount',
        'source_type',
        'source_id',
        'occurred_at',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'occurred_at' => 'date',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Tanda mutasi untuk penjumlahan saldo.
     */
    public function signedAmount(): string
    {
        return $this->direction === self::DIRECTION_OUTBOUND
            ? '-'.$this->amount
            : (string) $this->amount;
    }

    /**
     * Mutasi pembelian untuk satu dokumen.
     */
    public function purchase(): ?PurchaseDocument
    {
        if ($this->source_type !== self::SOURCE_PURCHASE || $this->source_id === null) {
            return null;
        }

        return PurchaseDocument::query()->find($this->source_id);
    }
}
