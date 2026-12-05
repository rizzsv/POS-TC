<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Master kategori biaya per business (FT-03).
 *
 * `is_operating_expense` memisahkan biaya operasional (laba operasional)
 * dari pengeluaran nonoperasional seperti modal dan pengambilan pribadi
 * (Handbook v2.0 §8).
 */
class ExpenseCategory extends Model
{
    use HasFactory, HasUuids, SoftDeletes;

    protected $fillable = [
        'business_id',
        'code',
        'name',
        'description',
        'is_operating_expense',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_operating_expense' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }
}
