<?php

namespace App\Console\Commands;

use App\Models\ReportExport;
use App\Services\Reports\ExportService;
use Illuminate\Console\Command;

/**
 * Membersihkan berkas ekspor yang sudah kedaluwarsa (FT-18).
 *
 * Dua alasan berkas dihapus:
 * 1. `expires_at` lewat — isinya sudah tidak boleh diunduh lagi.
 * 2. Baris `failed` yang masih menyimpan path — sisa percobaan yang gagal.
 *
 * Baris record-nya tetap disimpan: ia menyatakan bahwa ekspor pernah diminta,
 * oleh siapa, dan dengan filter apa. Yang dihapus hanya berkasnya.
 */
class PruneReportExports extends Command
{
    protected $signature = 'reports:prune-exports';

    protected $description = 'Menghapus berkas ekspor laporan yang sudah kedaluwarsa';

    public function handle(ExportService $exports): int
    {
        $removed = 0;

        ReportExport::query()
            ->whereNotNull('path')
            ->where(function ($query): void {
                $query->where('expires_at', '<', now())
                    ->orWhere('status', ReportExport::STATUS_FAILED);
            })
            ->orderBy('id')
            ->chunkById(200, function ($records) use ($exports, &$removed): void {
                foreach ($records as $record) {
                    $exports->deleteFile($record);

                    $record->forceFill(['path' => null])->save();
                    $removed++;
                }
            });

        $this->info("{$removed} berkas ekspor dihapus.");

        return self::SUCCESS;
    }
}
