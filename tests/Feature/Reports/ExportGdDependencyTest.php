<?php

namespace Tests\Feature\Reports;

use App\Support\RuntimeExtensionGuard;
use Dompdf\Dompdf;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian P0 jalur ketergantungan ekstensi GD:
 *
 * - Dengan GD aktif: jalur ekspor nyata XLSX (PhpSpreadsheet) & PDF (Dompdf) berhasil.
 * - Tanpa GD (proses PHP terisolasi `-n`): guard gagal dengan pesan jelas.
 */
class ExportGdDependencyTest extends TestCase
{
    public function test_xlsx_and_pdf_export_paths_succeed_with_gd_enabled(): void
    {
        RuntimeExtensionGuard::requireExtension('gd', 'ekspor laporan XLSX/PDF');

        // 1. Jalur nyata PhpSpreadsheet XLSX.
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Laporan Uji GD');
        $sheet->setCellValue('B1', '125000');

        $xlsxPath = tempnam(sys_get_temp_dir(), 'pos-gd-xlsx-');
        $this->assertNotFalse($xlsxPath);

        try {
            (new Xlsx($spreadsheet))->save($xlsxPath);
            $bytes = (string) file_get_contents($xlsxPath);
            $this->assertGreaterThan(100, strlen($bytes));
            $this->assertStringStartsWith('PK', $bytes);
        } finally {
            @unlink($xlsxPath);
        }

        // 2. Jalur nyata Dompdf PDF (termasuk gambar PNG data-URI yang memicu GD).
        $img = imagecreatetruecolor(2, 2);
        $this->assertNotFalse($img);
        ob_start();
        imagepng($img);
        $pngBytes = (string) ob_get_clean();
        imagedestroy($img);

        $dataUri = 'data:image/png;base64,'.base64_encode($pngBytes);
        $dompdf = new Dompdf(['isRemoteEnabled' => false]);
        $dompdf->loadHtml('<html><body><h1>Uji PDF GD</h1><img src="'.$dataUri.'" width="2" height="2" /></body></html>', 'UTF-8');
        $dompdf->setPaper('a4', 'landscape');
        $dompdf->render();

        $pdfBytes = (string) $dompdf->output();
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertGreaterThan(500, strlen($pdfBytes));
    }

    public function test_missing_gd_fails_fast_with_clear_message_in_isolated_php_process(): void
    {
        // Verifikasi langsung guard saat checker melaporkan GD tidak aktif.
        try {
            RuntimeExtensionGuard::requireExtension('gd', 'ekspor laporan XLSX', static fn (): bool => false);
            $this->fail('Guard harus gagal ketika GD tidak aktif.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString("Ekstensi PHP wajib 'gd' tidak aktif", $e->getMessage());
        }

        // Verifikasi pada subprocess PHP terisolasi tanpa php.ini (`php -n`),
        // sehingga ekstensi GD benar-benar tidak dimuat tanpa mengubah PHP host.
        $autoload = base_path('vendor/autoload.php');
        $code = sprintf(
            'require %s; App\Support\RuntimeExtensionGuard::requireExtension("gd", "ekspor laporan XLSX/PDF");',
            var_export($autoload, true),
        );

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open([PHP_BINARY, '-n', '-r', $code], $descriptors, $pipes);
        $this->assertIsResource($proc);

        fclose($pipes[0]);
        $stdout = (string) stream_get_contents($pipes[1]);
        $stderr = (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($proc);

        $combined = $stdout.$stderr;
        $this->assertNotSame(0, $exitCode, 'Subprocess tanpa GD harus keluar dengan status gagal.');
        $this->assertStringContainsString("Ekstensi PHP wajib 'gd' tidak aktif", $combined);
    }
}
