<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Batch impor master barang (FT-19).
 *
 * @property Carbon|null $validated_at
 * @property Carbon|null $posting_started_at
 * @property Carbon|null $posted_at
 *
 * Status mengikuti mesin eksplisit:
 *
 *   uploaded → validated → posting → posted
 *                    ↘ failed   ↘ rejected
 *
 * `failed` dipakai ketika posting gagal di tengah jalan (rollback penuh).
 * `rejected` dipakai ketika posting ditolak sebelum menyentuh data (stale
 * preview, file berubah, batch sudah diposting).
 *
 * Perubahan status ke `posting` dilakukan lewat conditional UPDATE di service,
 * bukan `save()`, sehingga dua request bersamaan hanya menghasilkan satu
 * posting. Kolom status juga dijaga CHECK di database.
 */
class ProductImportBatch extends Model
{
    use HasUuids;

    public const STATUS_UPLOADED = 'uploaded';

    public const STATUS_VALIDATED = 'validated';

    public const STATUS_POSTING = 'posting';

    public const STATUS_POSTED = 'posted';

    public const STATUS_FAILED = 'failed';

    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'business_id',
        'uploaded_by',
        'original_name',
        'disk',
        'path',
        'content_hash',
        'status',
        'total_rows',
        'valid_rows',
        'invalid_rows',
        'failure_reason',
        'validated_at',
        'posting_started_at',
        'posted_at',
    ];

    protected function casts(): array
    {
        return [
            'total_rows' => 'integer',
            'valid_rows' => 'integer',
            'invalid_rows' => 'integer',
            'validated_at' => 'datetime',
            'posting_started_at' => 'datetime',
            'posted_at' => 'datetime',
        ];
    }

    public function rows(): HasMany
    {
        return $this->hasMany(ProductImportRow::class, 'batch_id')->orderBy('line_number');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Apakah batch dapat diposting sekarang.
     */
    public function isPostable(): bool
    {
        return $this->status === self::STATUS_VALIDATED && $this->invalid_rows === 0 && $this->total_rows > 0;
    }
}
