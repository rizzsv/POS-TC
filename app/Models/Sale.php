<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokumen penjualan POS (FT-10).
 *
 * @property string $gross_amount Subtotal barang sebelum pembulatan (cast `decimal:4`).
 * @property string $total_amount Total penjualan yang harus dibayar (cast `decimal:4`).
 * @property string $paid_amount Jumlah alokasi pembayaran (cast `decimal:4`).
 * @property string $change_amount Kembalian tunai (cast `decimal:4`).
 */
class Sale extends Model
{
    use HasUuids;

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'business_id',
        'location_id',
        'document_number',
        'transaction_date',
        'gross_amount',
        'total_amount',
        'paid_amount',
        'change_amount',
        'status',
        'idempotency_key',
        'payload_hash',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'transaction_date' => 'date',
            'gross_amount' => 'decimal:4',
            'total_amount' => 'decimal:4',
            'paid_amount' => 'decimal:4',
            'change_amount' => 'decimal:4',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * @return HasMany<SalePayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(SalePayment::class);
    }
}
