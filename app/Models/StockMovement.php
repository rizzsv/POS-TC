<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris ledger mutasi stok (FT-07).
 *
 * Append-only: database menolak UPDATE, DELETE, dan TRUNCATE (I1). Model ini
 * tidak menyediakan jalur ubah atau hapus; koreksi dicatat sebagai mutasi
 * baru dari modul sumber, bukan reversal di ledger.
 *
 * Kuantitas dan nilai bertanda: masuk positif, keluar negatif. Snapshot
 * `*_after` menyimpan saldo setelah mutasi agar kartu stok dapat dibaca
 * tanpa agregasi ulang.
 *
 * @property string $average_cost_after HPP berjalan setelah mutasi (cast `decimal:8`).
 */
class StockMovement extends Model
{
    use HasUuids;

    public const TYPE_OPENING = 'opening';

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ISSUE = 'issue';

    /**
     * Jenis mutasi yang valid saat ini.
     *
     * `receipt` dan `issue` disediakan untuk FT-05/FT-10; belum ada jalur
     * pengguna yang menulisnya sampai modul sumber tersedia.
     *
     * @var array<int, string>
     */
    public const TYPES = [self::TYPE_OPENING, self::TYPE_RECEIPT, self::TYPE_ISSUE];

    protected $fillable = [
        'business_id',
        'location_id',
        'product_id',
        'movement_type',
        'quantity_delta',
        'value_delta',
        'quantity_after',
        'inventory_value_after',
        'average_cost_after',
        'source_reference',
        'physical_date',
        'posted_at',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'quantity_delta' => 'decimal:6',
            'value_delta' => 'decimal:4',
            'quantity_after' => 'decimal:6',
            'inventory_value_after' => 'decimal:4',
            'average_cost_after' => 'decimal:8',
            'physical_date' => 'date',
            'posted_at' => 'datetime',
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

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
