<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris item pembelian (FT-05).
 *
 * Nilai yang berkaitan dengan uang disimpan sebagai string berkas desimal:
 *
 * - `quantity` pada satuan pembelian.
 * - `conversion_factor_snapshot` faktor konversi saat transaksi dibuat, agar
 *   histori tidak berubah ketika master satuan produk diubah kemudian.
 * - `base_quantity` hasil konversi ke satuan dasar; ini yang masuk ke ledger stok.
 * - `unit_price` harga beli aktual per satuan pembelian.
 * - `line_value` harga beli dikali kuantitas, sebelum ongkir.
 * - `allocated_shipping_cost` bagian ongkir untuk baris ini.
 * - `acquisition_value` nilai perolehan baris = line_value + alokasi ongkir.
 */
class PurchaseItem extends Model
{
    use HasUuids;

    protected $fillable = [
        'purchase_document_id',
        'product_id',
        'product_unit_id',
        'product_name_snapshot',
        'sku_snapshot',
        'unit_name_snapshot',
        'quantity',
        'conversion_factor_snapshot',
        'base_quantity',
        'unit_price',
        'line_value',
        'allocated_shipping_cost',
        'acquisition_value',
        'average_cost_after',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:6',
            'conversion_factor_snapshot' => 'decimal:6',
            'base_quantity' => 'decimal:6',
            'unit_price' => 'decimal:4',
            'line_value' => 'decimal:4',
            'allocated_shipping_cost' => 'decimal:4',
            'acquisition_value' => 'decimal:4',
            'average_cost_after' => 'decimal:8',
        ];
    }

    public function document(): BelongsTo
    {
        return $this->belongsTo(PurchaseDocument::class, 'purchase_document_id');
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
