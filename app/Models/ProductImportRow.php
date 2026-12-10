<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu baris hasil parse impor master barang (FT-19).
 *
 * @property int $line_number
 * @property array<string, string>|null $normalized
 *
 * `raw` menyimpan sel mentah dan `normalized` menyimpan hasil olahan validator.
 * Keduanya disimpan agar posting dapat memakai hasil yang sudah dinilai tanpa
 * membaca ulang file, sementara pengguna tetap dapat meninjau apa yang dibaca
 * sistem. Data ini adalah data bisnis (nama barang, SKU) dan tidak boleh
 * ditulis ke log aplikasi.
 */
class ProductImportRow extends Model
{
    use HasUuids;

    protected $fillable = [
        'batch_id',
        'line_number',
        'raw',
        'normalized',
        'is_valid',
        'errors',
    ];

    protected function casts(): array
    {
        return [
            'line_number' => 'integer',
            'raw' => 'array',
            'normalized' => 'array',
            'is_valid' => 'boolean',
            'errors' => 'array',
        ];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(ProductImportBatch::class, 'batch_id');
    }
}
