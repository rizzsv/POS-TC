<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Berkas ekspor laporan (FT-18).
 *
 * @property Carbon|null $expires_at
 * @property Carbon|null $completed_at
 *
 * Pemilik berkas adalah `requested_by`. Status menentukan apakah berkas boleh
 * diunduh, bukan sekadar keberadaan berkas di disk:
 *
 * - `queued` / `processing`: belum ada berkas.
 * - `completed`: berkas ada dan dapat diunduh sampai `expires_at`.
 * - `failed`: tidak ada berkas; unduhan ditolak.
 *
 * Kolom `path` tidak pernah diekspos ke klien. Unduhan lewat endpoint yang
 * memeriksa pemilik dan masa berlaku.
 */
class ReportExport extends Model
{
    use HasUuids;

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const FORMAT_CSV = 'csv';

    public const FORMAT_XLSX = 'xlsx';

    public const FORMAT_PDF = 'pdf';

    /**
     * @var array<int, string>
     */
    public const FORMATS = [self::FORMAT_CSV, self::FORMAT_XLSX, self::FORMAT_PDF];

    protected $fillable = [
        'business_id',
        'requested_by',
        'report',
        'format',
        'status',
        'filters',
        'disk',
        'path',
        'original_name',
        'size',
        'row_count',
        'error',
        'expires_at',
        'completed_at',
    ];

    protected function casts(): array
    {
        return [
            'filters' => 'array',
            'size' => 'integer',
            'row_count' => 'integer',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    /**
     * Berkas hanya dapat diunduh bila selesai, belum kedaluwarsa, dan ada.
     */
    public function isDownloadable(?int $now = null): bool
    {
        if ($this->status !== self::STATUS_COMPLETED || $this->path === null) {
            return false;
        }

        $expiresAt = $this->expires_at;

        if ($expiresAt === null) {
            return false;
        }

        return $expiresAt->getTimestamp() > ($now ?? now()->getTimestamp());
    }
}
