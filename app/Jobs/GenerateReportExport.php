<?php

namespace App\Jobs;

use App\Models\ReportExport;
use App\Models\User;
use App\Services\Reports\ExportService;
use App\Services\Reports\ReportFilters;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Ekspor laporan besar dijalankan di queue (FR-RPT-011).
 *
 * Job ini **idempotent terhadap record-nya**: ia bekerja pada satu baris
 * `report_exports` yang sudah dibuat sebelum dispatch, tidak pernah membuat
 * record baru. Bila job diulang (retry atau dispatch ganda), hasil percobaan
 * sebelumnya dihapus dan ditulis ulang pada record yang sama.
 *
 * Status dijaga pada tiga nilai yang dapat dibaca UI: `processing` selama
 * berjalan, `completed` bila berkas siap, `failed` bila menyerah. Kegagalan
 * tidak meninggalkan berkas setengah jadi: berkas percobaan sebelumnya dihapus
 * lebih dulu, dan kegagalan di tengah penulisan menghapus berkas yang baru
 * dibuat.
 *
 * Hak HPP dibekukan pada saat dispatch (`includeHpp`) berdasarkan kondisi
 * pemohon ketika meminta, bukan dihitung ulang saat job berjalan.
 */
class GenerateReportExport implements ShouldQueue
{
    use Queueable;

    /** Percobaan ulang terbatas; ekspor yang gagal tiga kali dilaporkan gagal. */
    public int $tries = 3;

    /** Ekspor besar butuh waktu lebih dari default worker 90 detik. */
    public int $timeout = 300;

    public function __construct(
        public readonly string $exportId,
        public readonly bool $includeHpp,
    ) {}

    public function handle(ExportService $exports): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null) {
            // Record hilang: tidak ada yang bisa dikerjakan, dan membuat file
            // tanpa record akan menjadi berkas yatim yang tidak dapat diaudit.
            return;
        }

        // Record yang sudah selesai tidak diproses ulang, agar retry tidak
        // menggandakan berkas atau mengulang pekerjaan yang berhasil.
        if ($export->status === ReportExport::STATUS_COMPLETED && $export->isDownloadable()) {
            return;
        }

        $export->forceFill(['status' => ReportExport::STATUS_PROCESSING, 'error' => null])->save();

        // Sisa percobaan sebelumnya dibersihkan dulu supaya tidak ada dua berkas
        // untuk satu record.
        $exports->deleteFile($export);

        $actor = User::query()->find($export->requested_by);

        if ($actor === null) {
            $this->markFailed($export, 'Pemohon ekspor tidak ditemukan.');

            return;
        }

        $filters = $this->filtersFrom($export);

        try {
            $result = $exports->write(
                $export->report,
                $export->format,
                $actor,
                $filters,
                $this->includeHpp,
                $export->id,
            );
        } catch (Throwable $e) {
            $this->markFailed($export, $e->getMessage());

            throw $e;
        }

        $export->forceFill([
            'status' => ReportExport::STATUS_COMPLETED,
            'path' => $result['path'],
            'disk' => 'local',
            'original_name' => $result['name'],
            'size' => $result['size'],
            'row_count' => $result['rows'],
            'error' => null,
            'completed_at' => now(),
            'expires_at' => now()->addHours((int) config('reports.expiry_hours', 24)),
        ])->save();
    }

    /**
     * Dipanggil setelah seluruh percobaan habis.
     */
    public function failed(?Throwable $e): void
    {
        $export = ReportExport::query()->find($this->exportId);

        if ($export === null) {
            return;
        }

        $this->markFailed($export, $e?->getMessage() ?? 'Ekspor gagal tanpa pesan.');
    }

    private function markFailed(ReportExport $export, string $message): void
    {
        $export->forceFill([
            'status' => ReportExport::STATUS_FAILED,
            'error' => mb_substr($message, 0, 1000),
            'path' => null,
            'completed_at' => null,
            'expires_at' => null,
        ])->save();

        Log::warning('Ekspor laporan gagal.', [
            'export_id' => $export->id,
            'report' => $export->report,
            'format' => $export->format,
            'error' => $message,
        ]);
    }

    /**
     * Filter disimpan sebagai JSON pada record agar job memakai parameter yang
     * sama dengan permintaan aslinya, bukan parameter yang dihitung ulang.
     */
    private function filtersFrom(ReportExport $export): ReportFilters
    {
        /** @var array<string, mixed> $stored */
        $stored = $export->filters;

        return new ReportFilters(
            from: (string) $stored['from'],
            to: (string) $stored['to'],
            locationId: isset($stored['location']) && $stored['location'] !== '' ? (string) $stored['location'] : null,
            extra: array_map('strval', $stored['extra'] ?? []),
        );
    }
}
