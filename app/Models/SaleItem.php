<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris item penjualan (FT-10).
 *
 * Seluruh nilai yang memengaruhi uang dan HPP disimpan sebagai snapshot pada
 * saat posting, sehingga mengubah master produk, satuan, harga, atau HPP
 * setelahnya tidak mengubah histori transaksi.
 *
 * @property string $quantity Kuantitas pada satuan transaksi (cast `decimal:6`).
 * @property string $conversion_factor_snapshot Faktor konversi saat transaksi (cast `decimal:6`).
 * @property string $base_quantity Kuantitas dalam satuan dasar (cast `decimal:6`).
 * @property string $unit_price_snapshot Harga jual per satuan saat transaksi (cast `decimal:4`).
 * @property string $line_total Nilai baris (cast `decimal:4`).
 * @property string $hpp_unit_cost_snapshot HPP per unit saat transaksi (cast `decimal:8`).
 * @property string $hpp_total_snapshot Total HPP baris (cast `decimal:4`).
 */
class SaleItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'sale_id',
        'product_id',
        'product_unit_id',
        'product_name_snapshot',
        'sku_snapshot',
        'unit_name_snapshot',
        'quantity',
        'conversion_factor_snapshot',
        'base_quantity',
        'unit_price_snapshot',
        'line_total',
        'hpp_unit_cost_snapshot',
        'hpp_total_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'conversion_factor_snapshot' => 'decimal:6',
            'base_quantity' => 'decimal:6',
            'unit_price_snapshot' => 'decimal:4',
            'line_total' => 'decimal:4',
            'hpp_unit_cost_snapshot' => 'decimal:8',
            'hpp_total_snapshot' => 'decimal:4',
        ];
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function productUnit(): BelongsTo
    {
        return $this->belongsTo(ProductUnit::class);
    }
}
