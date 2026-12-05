<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master pemasok per business (FT-03).
 *
 * Sesuai Handbook v2.0 FT-03: data pemasok meliputi nama dan kontak. Kolom
 * lain mengikuti ERD `suppliers`; termin default dipakai saat modul pembelian
 * tersedia nanti.
 *
 * Pemasok yang sudah direferensikan transaksi dinonaktifkan, bukan dihapus.
 * Modul transaksi belum ada, jadi proteksi itu baru berlaku ketika tabel
 * referensinya tersedia.
 */
class Supplier extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'code',
        'name',
        'phone',
        'email',
        'address',
        'default_due_days',
        'is_active',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'default_due_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
