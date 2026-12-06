<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jejak perubahan HPP untuk satu mutasi stok (FT-08).
 *
 * Append-only: database menolak `UPDATE` dan `DELETE`, sehingga histori HPP
 * tidak dapat ditimpa. Satu mutasi menghasilkan tepat satu cost event,
 * dijaga unique constraint pada `stock_movement_id`.
 *
 * Baris ini yang menjadi bukti snapshot: `unit_cost_snapshot` adalah HPP
 * berjalan pada saat mutasi diposting, bukan hasil hitung ulang ketika
 * laporan dibuka.
 */
class CostEvent extends Model
{
    use HasUuids;

    public const TYPE_OPENING = 'opening';

    public const TYPE_RECEIPT = 'receipt';

    public const TYPE_ISSUE = 'issue';

    /**
     * @var array<int, string>
     */
    public const TYPES = [self::TYPE_OPENING, self::TYPE_RECEIPT, self::TYPE_ISSUE];

    protected $fillable = [
        'business_id',
        'location_id',
        'product_id',
        'stock_movement_id',
        'event_type',
        'source_reference',
        'quantity_before',
        'inventory_value_before',
        'average_cost_before',
        'quantity_delta',
        'value_delta',
        'quantity_after',
        'inventory_value_after',
        'unit_cost_snapshot',
        'physical_date',
        'posted_at',
        'created_by',
    ];

    /**
     * Seluruh nilai uang dibaca sebagai string, bukan float.
     */
    protected function casts(): array
    {
        return [
            'quantity_before' => 'decimal:6',
            'inventory_value_before' => 'decimal:4',
            'average_cost_before' => 'decimal:8',
            'quantity_delta' => 'decimal:6',
            'value_delta' => 'decimal:4',
            'quantity_after' => 'decimal:6',
            'inventory_value_after' => 'decimal:4',
            'unit_cost_snapshot' => 'decimal:8',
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

    public function movement(): BelongsTo
    {
        return $this->belongsTo(StockMovement::class, 'stock_movement_id');
    }
}
