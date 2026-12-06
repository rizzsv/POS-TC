<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu alokasi pembayaran pada penjualan (FT-10).
 *
 * Satu penjualan dapat memiliki beberapa alokasi (tunai, transfer, QRIS).
 * Setiap alokasi menunjuk metode pembayaran dan akun tujuan dari master FT-03.
 *
 * Kembalian hanya berasal dari bagian tunai: `change_amount` dihitung dari
 * selisih uang tunai diterima dengan alokasi tunai, dan pembayaran nontunai
 * tidak menghasilkan kembalian.
 *
 * @property string $amount Nominal yang dibayarkan pada metode ini (cast `decimal:4`).
 * @property string|null $cash_received Uang tunai diterima, hanya untuk tunai (cast `decimal:4`).
 * @property string $change_amount Kembalian dari alokasi tunai (cast `decimal:4`).
 */
class SalePayment extends Model
{
    use HasUuids;

    protected $fillable = [
        'sale_id',
        'payment_method_id',
        'account_id',
        'amount',
        'cash_received',
        'change_amount',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:4',
            'cash_received' => 'decimal:4',
            'change_amount' => 'decimal:4',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function paymentMethod(): BelongsTo
    {
        return $this->belongsTo(PaymentMethod::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
