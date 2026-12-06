<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Relasi produk dengan satuannya, beserta harga per satuan.
 *
 * `conversion_factor` menyatakan banyaknya satuan dasar dalam satu satuan
 * ini. Satuan dasar selalu bernilai 1; wajib bilangan bulat positif sesuai
 * keputusan Project Owner C2, dibatasi CHECK constraint pada PostgreSQL.
 *
 * `purchase_price` adalah harga beli acuan dan `sale_price` harga jual
 * aktif. Keduanya nilai tetap per satuan, bukan HPP.
 *
 * @property string $conversion_factor Faktor konversi ke satuan dasar (cast `decimal:6`).
 * @property string $sale_price Harga jual aktif per satuan (cast `decimal:4`).
 */
class ProductUnit extends Model
{
    use HasFactory, HasUuids;

    protected $fillable = [
        'product_id',
        'unit_id',
        'conversion_factor',
        'is_base_unit',
        'allows_decimal',
        'is_active',
        'purchase_price',
        'sale_price',
    ];

    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:6',
            'is_base_unit' => 'boolean',
            'allows_decimal' => 'boolean',
            'is_active' => 'boolean',
            'purchase_price' => 'decimal:4',
            'sale_price' => 'decimal:4',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
