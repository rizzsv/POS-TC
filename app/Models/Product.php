<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Master produk per business.
 *
 * Keputusan Project Owner §B: tanpa soft delete dan tanpa archive. Produk
 * yang tidak direferensikan transaksi boleh dihapus permanen; produk yang
 * sudah direferensikan ditolak (ditegakkan `ProductService`).
 *
 * `is_active` adalah status aktif/nonaktif, bukan arsip: produk nonaktif
 * tidak dipakai pada transaksi baru tetapi barisnya tetap ada dan histori
 * tetap terbaca.
 *
 * Tanpa kolom harga: harga berada pada `product_units` per satuan.
 *
 * @property string $minimum_stock Batas stok minimum (cast `decimal:6`).
 */
class Product extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'business_id',
        'category_id',
        'base_unit_id',
        'sku',
        'name',
        'description',
        'minimum_stock',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            // Nilai desimal dibaca sebagai string agar tidak melewati float
            // saat dipakai untuk kalkulasi presisi.
            'minimum_stock' => 'decimal:6',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function baseUnit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'base_unit_id');
    }

    public function productUnits(): HasMany
    {
        return $this->hasMany(ProductUnit::class);
    }
}
