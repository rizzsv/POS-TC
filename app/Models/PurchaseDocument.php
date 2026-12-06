<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Dokumen pembelian satu langkah (FT-05).
 *
 * Satu baris mewakili satu kejadian bisnis lengkap: barang masuk, perubahan
 * HPP, dan kas keluar. Tidak ada PO, penerimaan terpisah, invoice pemasok,
 * utang, maupun approval — Handbook v2.0 menghapus semuanya.
 *
 * `gross_amount` subtotal barang, `shipping_cost` ongkir, `total_amount`
 * nilai perolehan yang dibayar dan sekaligus menjadi kas keluar.
 *
 * @property string $gross_amount Subtotal barang sebelum ongkir (cast `decimal:4`).
 * @property string $shipping_cost Ongkir yang dialokasikan (cast `decimal:4`).
 * @property string $total_amount Nilai perolehan yang dibayar (cast `decimal:4`).
 */
class PurchaseDocument extends Model
{
    use HasUuids;

    public const STATUS_POSTED = 'posted';

    protected $fillable = [
        'business_id',
        'location_id',
        'supplier_id',
        'account_id',
        'document_number',
        'transaction_date',
        'gross_amount',
        'shipping_cost',
        'total_amount',
        'notes',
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
            'shipping_cost' => 'decimal:4',
            'total_amount' => 'decimal:4',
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

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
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
     * @return HasMany<PurchaseItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }
}
