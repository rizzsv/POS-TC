<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Saldo persediaan per business + lokasi + produk (FT-07).
 *
 * Satu baris per identitas itu, dijaga unique constraint database (I6).
 * `inventory_value` adalah sumber kebenaran nilai persediaan; HPP berjalan
 * (`average_unit_cost`) diturunkan darinya, bukan sebaliknya.
 *
 * Tidak ada kolom status stok: Handbook v2.0 menghapus karantina.
 * Baris tidak dihapus: saldo yang sudah nol tetap tersimpan sebagai jejak.
 *
 * @property string $quantity Kuantitas dalam satuan dasar (cast `decimal:6`).
 * @property string $inventory_value Nilai persediaan, sumber kebenaran valuasi (cast `decimal:4`).
 * @property string $average_unit_cost HPP berjalan per unit (cast `decimal:8`).
 */
class InventoryBalance extends Model
{
    use HasUuids;

    protected $fillable = [
        'business_id',
        'location_id',
        'product_id',
        'quantity',
        'inventory_value',
        'average_unit_cost',
    ];

    /**
     * `decimal` di-cast ke string, bukan float: nilai uang tidak boleh
     * melewati float pada jalur mana pun, termasuk saat dibaca dari model.
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'inventory_value' => 'decimal:4',
            'average_unit_cost' => 'decimal:8',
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
}
