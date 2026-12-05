<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master akun kas dan bank per business (FT-03).
 *
 * ERD tidak menyimpan saldo pada `accounts`; saldo berasal dari mutasi
 * `cash_movements` plus saldo awal yang disiapkan sebelum operasional
 * (Handbook v2.0 §8). Karena itu model ini tidak punya kolom saldo dan tidak
 * boleh diisi bebas dari form.
 */
class Account extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    public const TYPE_CASH = 'cash';

    public const TYPE_BANK = 'bank';

    /**
     * @var array<int, string>
     */
    public const TYPES = [self::TYPE_CASH, self::TYPE_BANK];

    protected $fillable = [
        'business_id',
        'code',
        'name',
        'account_type',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
