<?php

namespace App\Services\Reports;

use App\Models\ReportExport;
use App\Models\User;
use App\Support\RuntimeExtensionGuard;
use Carbon\CarbonImmutable;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Pembuatan berkas ekspor laporan (FT-18).
 *
 * Tiga format, tiga sifat berbeda:
 *
 * - **CSV** ditulis baris demi baris ke stream. Tidak pernah menahan seluruh
 *   hasil di memori.
 * - **XLSX** memakai PhpSpreadsheet. Baris tetap ditulis per chunk, tetapi
 *   pustaka ini menyimpan workbook di memori; karena itu ekspor besar
 *   dijalankan di queue, bukan di request.
 * - **PDF** dirender dompdf dari HTML. PDF memuat seluruh dokumen sebelum
 *   ditulis; jumlah baris dibatasi oleh pemanggil (queue).
 *
 * **Pemotongan kolom HPP** terjadi di sini, bukan di frontend: kolom bertanda
 * `hpp` dibuang dari daftar kolom maupun dari isi baris sebelum satu byte pun
 * ditulis. Berkas milik pengguna tanpa hak tidak pernah memuat HPP.
 */
class ExportService
{
    public function __construct(
        private readonly ReportService $reports,
    ) {}

    /**
     * Menulis berkas ke disk privat dan mengembalikan path relatifnya.
     *
     * @return array{path: string, size: int, rows: int, name: string}
     */
    public function write(
        string $report,
        string $format,
        User $actor,
        ReportFilters $filters,
        bool $includeHpp,
        string $exportId,
    ): array {
        $columns = $this->visibleColumns($report, $includeHpp);
        $metadata = $this->metadata($report, $actor, $filters);
        $path = $this->privatePath($exportId, $format);

        return match ($format) {
            ReportExport::FORMAT_CSV => $this->writeCsv($report, $actor, $filters, $columns, $metadata, $path, $includeHpp),
            ReportExport::FORMAT_XLSX => $this->writeXlsx($report, $actor, $filters, $columns, $metadata, $path, $includeHpp),
            ReportExport::FORMAT_PDF => $this->writePdf($report, $actor, $filters, $columns, $metadata, $path, $includeHpp),
            default => throw new \InvalidArgumentException("Format tidak dikenal: {$format}"),
        };
    }

    /**
     * Menghapus berkas milik satu record. Dipakai saat retry agar percobaan
     * sebelumnya tidak meninggalkan berkas yatim.
     */
    public function deleteFile(ReportExport $export): void
    {
        if ($export->path === null) {
            return;
        }

        $disk = Storage::disk($export->disk);

        if ($disk->exists($export->path)) {
            $disk->delete($export->path);
        }
    }

    /**
     * Kolom yang boleh dilihat pemohon.
     *
     * @return array<int, array{key: string, label: string, align: string, hpp: bool}>
     */
    public function visibleColumns(string $report, bool $includeHpp): array
    {
        return array_values(array_filter(
            $this->reports->columns($report),
            static fn (array $column): bool => $includeHpp || ! $column['hpp'],
        ));
    }

    /**
     * Baris yang boleh dilihat pemohon, sudah disanitasi untuk spreadsheet.
     *
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return array<int, array<string, string>>
     */
    public function visibleRows(array $rows, array $columns): array
    {
        $keys = array_column($columns, 'key');
        $numeric = $this->numericKeys($columns);
        $result = [];

        foreach ($rows as $row) {
            $filtered = [];

            foreach ($keys as $key) {
                $filtered[$key] = $row[$key] ?? '';
            }

            $result[] = SpreadsheetSanitizer::row($filtered, $numeric);
        }

        return $result;
    }

    /**
     * Kunci kolom yang harus tetap berupa angka, bukan teks.
     *
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return array<int, string>
     */
    public function numericKeys(array $columns): array
    {
        $numeric = [];

        foreach ($columns as $column) {
            if ($column['align'] === 'right') {
                $numeric[] = $column['key'];
            }
        }

        return $numeric;
    }

    public function metadata(string $report, User $actor, ReportFilters $filters): ExportMetadata
    {
        return ExportMetadata::build($report, $filters, $actor, $this->reports->filterValues($actor, $filters));
    }

    /**
     * Path privat di disk `local`. Nama berkas acak: tidak dapat ditebak dari
     * id record, dan tidak pernah ditampilkan ke klien.
     */
    private function privatePath(string $exportId, string $format): string
    {
        return 'reports/'.Str::uuid()->toString().'-'.$exportId.'.'.$format;
    }

    /**
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return array{path: string, size: int, rows: int, name: string}
     */
    private function writeCsv(
        string $report,
        User $actor,
        ReportFilters $filters,
        array $columns,
        ExportMetadata $metadata,
        string $path,
        bool $includeHpp,
    ): array {
        $disk = Storage::disk('local');
        $disk->makeDirectory('reports');
        $absolute = $disk->path($path);

        $handle = fopen($absolute, 'wb');

        if ($handle === false) {
            throw new \RuntimeException('Berkas ekspor tidak dapat dibuat.');
        }

        $rows = 0;

        try {
            // Metadata di atas berkas, sebagai pasangan label–nilai.
            foreach ($metadata->lines() as [$label, $value]) {
                fputcsv($handle, [SpreadsheetSanitizer::text($label), SpreadsheetSanitizer::text($value)]);
            }
            fputcsv($handle, []);

            fputcsv($handle, array_map(static fn (array $c): string => SpreadsheetSanitizer::text($c['label']), $columns));

            $numeric = $this->numericKeys($columns);
            $keys = array_column($columns, 'key');

            foreach ($this->iterateRows($report, $actor, $filters, $columns, $includeHpp) as $row) {
                $line = [];

                foreach ($keys as $key) {
                    $value = $row[$key] ?? '';

                    if (in_array($key, $numeric, true) && is_numeric($value)) {
                        // Angka ditulis mentah: CSV tidak punya tipe cell, dan
                        // membungkusnya dengan kutip membuat Excel membaca teks.
                        $line[] = $value;
                    } else {
                        $line[] = SpreadsheetSanitizer::text((string) $value);
                    }
                }

                fputcsv($handle, $line, escape: '');
                $rows++;
            }
        } finally {
            fclose($handle);
        }

        return [
            'path' => $path,
            'size' => (int) $disk->size($path),
            'rows' => $rows,
            'name' => $this->fileName($report, $filters, ReportExport::FORMAT_CSV, $metadata),
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return array{path: string, size: int, rows: int, name: string}
     */
    private function writeXlsx(
        string $report,
        User $actor,
        ReportFilters $filters,
        array $columns,
        ExportMetadata $metadata,
        string $path,
        bool $includeHpp,
    ): array {
        RuntimeExtensionGuard::requireExtension('gd', 'ekspor laporan XLSX');

        $disk = Storage::disk('local');
        $disk->makeDirectory('reports');

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Laporan');

        $line = 1;

        foreach ($metadata->lines() as [$label, $value]) {
            $sheet->setCellValue('A'.$line, SpreadsheetSanitizer::text($label));
            $sheet->setCellValue('B'.$line, SpreadsheetSanitizer::text($value));
            $line++;
        }

        $line++;
        $headerRow = $line;

        $columnIndex = 1;

        foreach ($columns as $column) {
            $sheet->setCellValue(
                $this->cellName($columnIndex, $line),
                SpreadsheetSanitizer::text($column['label']),
            );
            $sheet->getColumnDimension($this->columnLetter($columnIndex))->setWidth(18);
            $columnIndex++;
        }

        $sheet->getStyle($this->rowRange(1, count($columns), $headerRow))->getFont()->setBold(true);

        $line++;
        $numeric = $this->numericKeys($columns);
        $keys = array_column($columns, 'key');
        $written = 0;

        foreach ($this->iterateRows($report, $actor, $filters, $columns, $includeHpp) as $row) {
            $columnIndex = 1;

            foreach ($keys as $key) {
                $value = (string) ($row[$key] ?? '');

                $coordinate = $this->cellName($columnIndex, $line);

                if (in_array($key, $numeric, true) && is_numeric($value)) {
                    // Nilai uang/kuantitas tetap numerik supaya dapat dijumlahkan
                    // di spreadsheet. Format angka dipasang sekali per kolom
                    // setelah semua baris, bukan per cell: satu style per cell
                    // menghabiskan memori dan menggagalkan ekspor ribuan baris.
                    $sheet->setCellValue($coordinate, (float) $value);
                } else {
                    // Teks ditulis eksplisit sebagai string: tanpa ini
                    // PhpSpreadsheet dapat menafsirkan nilai berawalan `=` sebagai
                    // formula.
                    $sheet->setCellValueExplicit(
                        $coordinate,
                        SpreadsheetSanitizer::text($value),
                        DataType::TYPE_STRING,
                    );
                }

                $columnIndex++;
            }

            $line++;
            $written++;
        }

        // Format angka dipasang per kolom untuk seluruh rentang data.
        foreach ($columns as $index => $column) {
            if (! in_array($column['key'], $numeric, true)) {
                continue;
            }

            $letter = $this->columnLetter($index + 1);
            $sheet->getStyle($letter.($headerRow + 1).':'.$letter.($line - 1))
                ->getNumberFormat()
                ->setFormatCode('#,##0.00####');
        }

        $sheet->freezePane($this->cellName(1, $headerRow + 1));

        $writer = new Xlsx($spreadsheet);
        $writer->save($disk->path($path));
        $spreadsheet->disconnectWorksheets();

        return [
            'path' => $path,
            'size' => (int) $disk->size($path),
            'rows' => $written,
            'name' => $this->fileName($report, $filters, ReportExport::FORMAT_XLSX, $metadata),
        ];
    }

    /**
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return array{path: string, size: int, rows: int, name: string}
     */
    private function writePdf(
        string $report,
        User $actor,
        ReportFilters $filters,
        array $columns,
        ExportMetadata $metadata,
        string $path,
        bool $includeHpp,
    ): array {
        RuntimeExtensionGuard::requireExtension('gd', 'ekspor laporan PDF');

        $disk = Storage::disk('local');
        $disk->makeDirectory('reports');

        $rows = [];
        $note = null;

        foreach ($this->iterateRows($report, $actor, $filters, $columns, $includeHpp) as $row) {
            $rows[] = $row;
        }

        $data = $this->reports->run($report, $actor, $filters);
        $note = $data['location_wide_note'] ?? null;

        $html = view('reports.pdf', [
            'metadata' => $metadata,
            'columns' => $columns,
            'rows' => $rows,
            'note' => $note,
            'totals' => array_filter(
                $this->reports->totals($report, $rows, $actor, $filters),
                static fn (array $total): bool => $includeHpp || ! in_array($total['label'], ['Total HPP', 'Laba kotor', 'Laba operasional', 'Nilai Stok Saat Ini'], true),
            ),
        ])->render();

        $dompdf = new Dompdf([
            'isRemoteEnabled' => false,
            'isHtml5ParserEnabled' => true,
            'defaultFont' => 'DejaVu Sans',
        ]);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('a4', 'landscape');
        $dompdf->render();

        $disk->put($path, $dompdf->output());

        return [
            'path' => $path,
            'size' => (int) $disk->size($path),
            'rows' => count($rows),
            'name' => $this->fileName($report, $filters, ReportExport::FORMAT_PDF, $metadata),
        ];
    }

    /**
     * Generator baris yang sudah dipotong sesuai hak dan disanitasi.
     *
     * Dilakukan dengan `cursor()`, bukan `chunk()`: generator berhenti di
     * sekitar satu model pada satu waktu, sehingga ekspor besar tidak memuat
     * seluruh hasil ke memori sebelum berkas selesai ditulis.
     *
     * @param  array<int, array{key: string, label: string, align: string, hpp: bool}>  $columns
     * @return \Generator<int, array<string, string>>
     */
    private function iterateRows(string $report, User $actor, ReportFilters $filters, array $columns, bool $includeHpp): \Generator
    {
        $keys = array_column($columns, 'key');
        $numeric = $this->numericKeys($columns);

        if ($report === ReportCatalog::PROFIT) {
            $rows = $this->visibleRows($this->reports->run($report, $actor, $filters)['rows'], $columns);

            foreach ($rows as $row) {
                yield $row;
            }

            return;
        }

        foreach ($this->reports->rowsCursor($report, $actor, $filters) as $row) {
            $filtered = [];

            foreach ($keys as $key) {
                $filtered[$key] = $row[$key] ?? '';
            }

            yield SpreadsheetSanitizer::row($filtered, $numeric);
        }
    }

    private function fileName(string $report, ReportFilters $filters, string $format, ?ExportMetadata $metadata = null): string
    {
        $locationSlug = Str::slug($metadata !== null && $metadata->location !== '' ? $metadata->location : 'semua-lokasi');

        return sprintf('%s_%s_%s_%s.%s', $report, $filters->from, $this->dayBefore($filters->to), $locationSlug, $format);
    }

    private function dayBefore(string $to): string
    {
        return CarbonImmutable::parse($to)->subDay()->toDateString();
    }

    private function columnLetter(int $column): string
    {
        return Coordinate::stringFromColumnIndex($column);
    }

    private function cellName(int $column, int $row): string
    {
        return Coordinate::stringFromColumnIndex($column).$row;
    }

    private function rowRange(int $fromColumn, int $toColumn, int $row): string
    {
        return $this->cellName($fromColumn, $row).':'.$this->cellName($toColumn, $row);
    }

    /**
     * Mengembalikan response unduhan untuk berkas milik satu record.
     */
    public function downloadResponse(ReportExport $export): StreamedResponse
    {
        return Storage::disk($export->disk)->download(
            (string) $export->path,
            (string) ($export->original_name ?? 'laporan.'.$export->format),
            ['Content-Type' => $this->mimeFor($export->format)],
        );
    }

    private function mimeFor(string $format): string
    {
        return match ($format) {
            ReportExport::FORMAT_CSV => 'text/csv; charset=UTF-8',
            ReportExport::FORMAT_XLSX => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ReportExport::FORMAT_PDF => 'application/pdf',
            default => 'application/octet-stream',
        };
    }
}
