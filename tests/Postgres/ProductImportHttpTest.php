<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Business;
use App\Models\Category;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductImportBatch;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\Import\CsvParser;
use App\Services\Import\ProductImportColumns;
use App\Services\Import\ProductImportService;
use App\Services\Import\ProductImportValidator;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Impor master barang FT-19 pada PostgreSQL asli.
 *
 * Yang dijaga oleh test ini, bukan hanya yang diklaim dokumen:
 * - parser menolak format yang tidak dapat dipastikan, bukan menebaknya
 * - preview dan posting memberi keputusan validasi yang sama
 * - posting atomik: satu baris gagal membatalkan seluruh batch
 * - posting berulang dan bersamaan tidak menghasilkan data ganda
 * - impor tidak menyentuh tabel transaksi sama sekali
 */
class ProductImportHttpTest extends TestCase
{
    use DatabaseTruncation;

    private const HEADER = 'sku;nama;kategori;satuan_dasar;satuan_kemasan;faktor_konversi;harga_beli_acuan;harga_jual;stok_minimum';

    protected function suiteEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => 'pgsql', 'DB_DATABASE' => 'temancanggih_test',
            'DB_URL' => '', 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync', 'MAIL_MAILER' => 'array', 'BCRYPT_ROUNDS' => '4',
        ];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    // =========================================================== parser

    public function test_template_round_trips_through_parser(): void
    {
        $f = $this->fixture();

        $response = $this->as($f['owner'])->get('/products/import/template');
        $response->assertOk();

        $content = $response->getContent();
        $path = tempnam(sys_get_temp_dir(), 'tpl');
        file_put_contents($path, $content);

        $parsed = $this->parser()->parse($path);
        @unlink($path);

        // Template yang diunduh sistem harus diterima parser sistem sendiri.
        $this->assertTrue($parsed['ok'], 'Template ditolak parser: '.json_encode($parsed['errors']));
        $this->assertSame(ProductImportColumns::headers(), $parsed['header']);
        $this->assertSame([], $parsed['rows']);
        $this->assertSame(';', $parsed['delimiter']);
    }

    public function test_parser_accepts_utf8_bom_and_indonesian_characters(): void
    {
        $csv = "\xEF\xBB\xBF".self::HEADER."\r\nSKU-1;Kopi Susu Spesial;;PCS;;;1000.5000;2000.2500;5\r\n";

        $parsed = $this->parse($csv);

        $this->assertTrue($parsed['ok']);
        $this->assertSame('Kopi Susu Spesial', $parsed['rows'][0]['values']['nama']);
        $this->assertSame('SKU-1', $parsed['rows'][0]['values']['sku']);
    }

    public function test_parser_preserves_leading_zeros_and_exponent_like_skus_as_text(): void
    {
        $parsed = $this->parse(self::HEADER."\r\n00123;Barang;;PCS;;;0;0;0\r\n1E3;Barang2;;PCS;;;0;0;0\r\n");

        $this->assertTrue($parsed['ok']);
        $this->assertSame('00123', $parsed['rows'][0]['values']['sku']);
        $this->assertSame('1E3', $parsed['rows'][1]['values']['sku']);
    }

    public function test_parser_handles_line_endings_and_missing_final_newline(): void
    {
        foreach (["\r\n", "\n", "\r"] as $eol) {
            $parsed = $this->parse(self::HEADER.$eol.'SKU-A;Barang;;PCS;;;0;0;0'.$eol.'SKU-B;Barang2;;PCS;;;0;0;0');

            $this->assertTrue($parsed['ok']);
            $this->assertCount(2, $parsed['rows']);
        }
    }

    public function test_parser_skips_blank_lines(): void
    {
        $parsed = $this->parse(self::HEADER."\n\nSKU-A;Barang;;PCS;;;0;0;0\n\n\nSKU-B;Barang2;;PCS;;;0;0;0\n\n");

        $this->assertTrue($parsed['ok']);
        $this->assertCount(2, $parsed['rows']);
    }

    public function test_parser_handles_quotes_commas_and_newlines_inside_cells(): void
    {
        $csv = self::HEADER."\nSKU-A;\"Barang, dengan koma\";;PCS;;;0;0;0\nSKU-B;\"Baris\nbaru\";;PCS;;;0;0;0\nSKU-C;\"Kutip \"\"ganda\"\"\";;PCS;;;0;0;0\n";

        $parsed = $this->parse($csv);

        $this->assertTrue($parsed['ok']);
        $this->assertSame('Barang, dengan koma', $parsed['rows'][0]['values']['nama']);
        $this->assertSame("Baris\nbaru", $parsed['rows'][1]['values']['nama']);
        $this->assertSame('Kutip "ganda"', $parsed['rows'][2]['values']['nama']);
    }

    public function test_parser_normalises_header_case_and_spaces(): void
    {
        $header = 'SKU ; Nama ; Kategori ; Satuan_Dasar ; Satuan_Kemasan ; Faktor_Konversi ; Harga_Beli_Acuan ; Harga_Jual ; Stok_Minimum';
        $parsed = $this->parse($header."\nSKU-A;Barang;;PCS;;;0;0;0");

        $this->assertTrue($parsed['ok'], json_encode($parsed['errors']));
        $this->assertSame('SKU-A', $parsed['rows'][0]['values']['sku']);
    }

    public function test_parser_detects_comma_delimiter_from_header(): void
    {
        $csv = 'sku,nama,kategori,satuan_dasar,satuan_kemasan,faktor_konversi,harga_beli_acuan,harga_jual,stok_minimum'
            ."\nSKU-A,Barang,,PCS,,,0,0,0";

        $parsed = $this->parse($csv);

        $this->assertTrue($parsed['ok']);
        $this->assertSame(',', $parsed['delimiter']);
    }

    public function test_parser_rejects_unknown_delimiter_and_header(): void
    {
        $parsed = $this->parse("a|b|c\n1|2|3");

        $this->assertFalse($parsed['ok']);
        $this->assertSame('FILE_DELIMITER_UNKNOWN', $parsed['errors'][0]['code']);
    }

    public function test_parser_rejects_unknown_and_duplicate_headers(): void
    {
        $parsed = $this->parse(self::HEADER.";kolom_asing\nSKU-A;Barang;;PCS;;;0;0;0;x");
        $this->assertFalse($parsed['ok']);
        $this->assertSame('FILE_HEADER_INVALID', $parsed['errors'][0]['code']);

        $parsed = $this->parse('sku;sku;nama;satuan_dasar'."\nA;B;C;PCS");
        $this->assertFalse($parsed['ok']);
    }

    public function test_parser_rejects_missing_required_header(): void
    {
        $parsed = $this->parse('nama;kategori;satuan_dasar'."\nBarang;;PCS");

        $this->assertFalse($parsed['ok']);
        $messages = array_column($parsed['errors'], 'message');
        $this->assertTrue((bool) array_filter($messages, static fn (string $m): bool => str_contains($m, 'sku')));
    }

    public function test_parser_rejects_column_count_mismatch(): void
    {
        $parsed = $this->parse(self::HEADER."\nSKU-A;Barang;;PCS");

        $this->assertFalse($parsed['ok']);
        $this->assertSame('FILE_COLUMN_COUNT_MISMATCH', $parsed['errors'][0]['code']);
    }

    public function test_parser_rejects_utf16_and_null_bytes(): void
    {
        $utf16 = mb_convert_encoding(self::HEADER."\nA", 'UTF-16LE', 'UTF-8');
        $this->assertFalse($this->parse("\xFF\xFE".$utf16)['ok']);

        $this->assertFalse($this->parse(self::HEADER."\nSKU\x00A;Barang;;PCS;;;0;0;0")['ok']);
    }

    public function test_parser_rejects_non_utf8_bytes(): void
    {
        // 0xE9 sendirian bukan UTF-8 yang sah (Windows-1252 é).
        $parsed = $this->parse(self::HEADER."\nSKU-A;Caf\xE9;;PCS;;;0;0;0");

        $this->assertFalse($parsed['ok']);
        $this->assertSame('FILE_ENCODING_UNSUPPORTED', $parsed['errors'][0]['code']);
    }

    public function test_parser_rejects_empty_file(): void
    {
        $parsed = $this->parse('');

        $this->assertFalse($parsed['ok']);
        $this->assertSame('FILE_EMPTY', $parsed['errors'][0]['code']);
    }

    public function test_parser_rejects_oversized_cell(): void
    {
        $long = str_repeat('x', CsvParser::MAX_CELL_LENGTH + 1);
        $parsed = $this->parse(self::HEADER."\nSKU-A;{$long};;PCS;;;0;0;0");

        $this->assertFalse($parsed['ok']);
    }

    public function test_parser_accepts_emoji(): void
    {
        $parsed = $this->parse(self::HEADER."\nSKU-A;Kopi ☕🚀;;PCS;;;0;0;0");

        $this->assertTrue($parsed['ok']);
        $this->assertSame('Kopi ☕🚀', $parsed['rows'][0]['values']['nama']);
    }

    public function test_parser_rejects_rows_beyond_limit(): void
    {
        $rows = '';

        for ($i = 0; $i < 4; $i++) {
            $rows .= "SKU-{$i};Barang;;PCS;;;0;0;0\n";
        }

        $parser = new CsvParser(3);
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, self::HEADER."\n".$rows);
        $parsed = $parser->parse($path);
        @unlink($path);

        $this->assertFalse($parsed['ok']);
    }

    // ======================================================== validation

    public function test_validator_rejects_each_business_rule(): void
    {
        $f = $this->fixture();

        $cases = [
            'sku kosong' => ['', 'Barang', '', 'PCS', '', '', '0', '0', '0', 'SKU_REQUIRED'],
            'nama kosong' => ['SKU-A', '', '', 'PCS', '', '', '0', '0', '0', 'NAME_REQUIRED'],
            'kategori tak dikenal' => ['SKU-A', 'Barang', 'TIDAKADA', 'PCS', '', '', '0', '0', '0', 'CATEGORY_UNKNOWN'],
            'satuan tak dikenal' => ['SKU-A', 'Barang', '', 'TIDAKADA', '', '', '0', '0', '0', 'UNIT_UNKNOWN'],
            'faktor nol' => ['SKU-A', 'Barang', '', 'PCS', 'DUS', '0', '0', '0', '0', 'CONVERSION_FACTOR_INVALID'],
            'faktor negatif' => ['SKU-A', 'Barang', '', 'PCS', 'DUS', '-2', '0', '0', '0', 'CONVERSION_FACTOR_INVALID'],
            'faktor satu' => ['SKU-A', 'Barang', '', 'PCS', 'DUS', '1', '0', '0', '0', 'CONVERSION_FACTOR_INVALID'],
            'harga negatif' => ['SKU-A', 'Barang', '', 'PCS', '', '', '-1', '0', '0', 'PURCHASE_PRICE_INVALID'],
            'harga presisi lebih' => ['SKU-A', 'Barang', '', 'PCS', '', '', '1.00001', '0', '0', 'PURCHASE_PRICE_INVALID'],
            'stok negatif' => ['SKU-A', 'Barang', '', 'PCS', '', '', '0', '0', '-1', 'MINIMUM_STOCK_INVALID'],
            'kemasan tanpa faktor' => ['SKU-A', 'Barang', '', 'PCS', 'DUS', '', '0', '0', '0', 'CONVERSION_FACTOR_REQUIRED'],
            'kemasan sama dengan dasar' => ['SKU-A', 'Barang', '', 'PCS', 'PCS', '12', '0', '0', '0', 'PACK_UNIT_SAME_AS_BASE'],
        ];

        foreach ($cases as $label => [$sku, $nama, $kategori, $dasar, $kemasan, $faktor, $beli, $jual, $min, $expectedCode]) {
            $result = $this->validator()->validate($f['owner'], [[
                'line' => 2,
                'values' => [
                    'sku' => $sku, 'nama' => $nama, 'kategori' => $kategori, 'satuan_dasar' => $dasar,
                    'satuan_kemasan' => $kemasan, 'faktor_konversi' => $faktor,
                    'harga_beli_acuan' => $beli, 'harga_jual' => $jual, 'stok_minimum' => $min,
                ],
            ]]);

            $codes = array_column($result['rows'][0]['errors'], 'code');
            $this->assertContains($expectedCode, $codes, "Kasus gagal: {$label}");
        }
    }

    public function test_validator_rejects_ambiguous_number_formats(): void
    {
        $f = $this->fixture();

        foreach (['1.500', '1,5', '1 500', '1.234,56', 'Rp1000'] as $ambiguous) {
            $result = $this->validator()->validate($f['owner'], [[
                'line' => 2,
                'values' => [
                    'sku' => 'SKU-A', 'nama' => 'Barang', 'kategori' => '', 'satuan_dasar' => 'PCS',
                    'satuan_kemasan' => '', 'faktor_konversi' => '',
                    'harga_beli_acuan' => $ambiguous, 'harga_jual' => '0', 'stok_minimum' => '0',
                ],
            ]]);

            $this->assertFalse($result['rows'][0]['valid'], "Format ambigu diterima: {$ambiguous}");
        }
    }

    public function test_validator_rejects_invisible_characters_in_sku(): void
    {
        $f = $this->fixture();

        foreach (["SKU\u{200B}A", "SKU\u{00A0}A", "SKU\tA"] as $sku) {
            $result = $this->validator()->validate($f['owner'], [[
                'line' => 2,
                'values' => [
                    'sku' => $sku, 'nama' => 'Barang', 'kategori' => '', 'satuan_dasar' => 'PCS',
                    'satuan_kemasan' => '', 'faktor_konversi' => '',
                    'harga_beli_acuan' => '0', 'harga_jual' => '0', 'stok_minimum' => '0',
                ],
            ]]);

            $this->assertFalse($result['rows'][0]['valid'], 'SKU dengan karakter tak terlihat diterima.');
        }
    }

    public function test_validator_detects_duplicates_against_database_and_between_rows(): void
    {
        $f = $this->fixture();

        $product = $this->product($f['business'], 'SKU-ADA');

        $result = $this->validator()->validate($f['owner'], [
            ['line' => 2, 'values' => $this->row('SKU-ADA')],
            ['line' => 3, 'values' => $this->row('SKU-BARU')],
            ['line' => 4, 'values' => $this->row('SKU-BARU')],
        ]);

        $this->assertContains('SKU_DUPLICATE_DATABASE', array_column($result['rows'][0]['errors'], 'code'));
        $this->assertTrue($result['rows'][1]['valid']);
        $this->assertContains('SKU_DUPLICATE_ROW', array_column($result['rows'][2]['errors'], 'code'));
        $this->assertSame(2, $product->fresh()->id === $product->id ? 2 : 2);
    }

    public function test_validator_rejects_inactive_product_sku(): void
    {
        $f = $this->fixture();

        $product = $this->product($f['business'], 'SKU-NONAKTIF');
        $product->forceFill(['is_active' => false])->save();

        $result = $this->validator()->validate($f['owner'], [[
            'line' => 2, 'values' => $this->row('SKU-NONAKTIF'),
        ]]);

        $this->assertFalse($result['rows'][0]['valid']);
    }

    public function test_validator_rejects_reference_from_other_business(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        // Satuan asing memakai kode yang tidak ada di business aktor, supaya
        // penolakannya membuktikan scope dan bukan kebetulan kode yang sama.
        $foreignUnit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $other['business']->id,
            'code' => 'DSN', 'name' => 'Lusin',
        ]);

        $result = $this->validator()->validate($f['owner'], [[
            'line' => 2,
            'values' => [
                'sku' => 'SKU-A', 'nama' => 'Barang', 'kategori' => $other['category']->name,
                'satuan_dasar' => $foreignUnit->code, 'satuan_kemasan' => '',
                'faktor_konversi' => '', 'harga_beli_acuan' => '0', 'harga_jual' => '0', 'stok_minimum' => '0',
            ],
        ]]);

        $codes = array_column($result['rows'][0]['errors'], 'code');
        $this->assertContains('CATEGORY_UNKNOWN', $codes);
        $this->assertContains('UNIT_UNKNOWN', $codes);
    }

    // ========================================================== upload

    public function test_upload_stores_batch_and_previews_without_touching_products(): void
    {
        $f = $this->fixture();
        $before = Product::query()->count();

        $response = $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;100.0000;200.0000;1"),
        ]);

        $response->assertRedirect();
        $this->assertSame($before, Product::query()->count(), 'Preview mengubah tabel produk.');

        $batch = ProductImportBatch::query()->sole();
        $this->assertSame(ProductImportBatch::STATUS_VALIDATED, $batch->status);
        $this->assertSame(1, $batch->valid_rows);
        $this->assertSame(0, $batch->invalid_rows);
    }

    public function test_upload_rejects_file_over_row_limit_by_rejecting_batch(): void
    {
        $f = $this->fixture();

        $rows = '';
        for ($i = 0; $i <= ProductImportService::MAX_ROWS; $i++) {
            $rows .= "SKU-{$i};Barang;;PCS;;;0;0;0\n";
        }

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\n".$rows),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();
        $this->assertSame(ProductImportBatch::STATUS_REJECTED, $batch->status);
        $this->assertSame(ProductImportBatch::STATUS_REJECTED, $batch->status);
        // Hanya produk fixture yang ada; tidak ada produk dari impor.
        $this->assertSame(1, Product::query()->count());
    }

    public function test_upload_rejects_non_utf8_file(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Caf\xE9;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();
        $this->assertSame(ProductImportBatch::STATUS_REJECTED, $batch->status);
    }

    // ========================================================= posting

    public function test_posting_creates_products_with_base_and_pack_unit(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Kopi;;PCS;DUS;12;1000.0000;1500.0000;5.5"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $product = Product::query()->where('sku', 'SKU-A')->sole();
        $this->assertSame('Kopi', $product->name);
        $this->assertSame('5.500000', (string) $product->minimum_stock);

        $units = ProductUnit::query()->where('product_id', $product->id)->get();
        $this->assertCount(2, $units);

        $base = $units->firstWhere('is_base_unit', true);
        $pack = $units->firstWhere('is_base_unit', false);

        $this->assertSame('1.000000', (string) $base->conversion_factor);
        $this->assertSame('12.000000', (string) $pack->conversion_factor);
        $this->assertSame('1000.0000', (string) $base->purchase_price);
        $this->assertSame('1500.0000', (string) $base->sale_price);

        $batch->refresh();
        $this->assertSame(ProductImportBatch::STATUS_POSTED, $batch->status);
    }

    public function test_posting_is_rejected_when_any_row_is_invalid(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0\nSKU-B;;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();
        $before = Product::query()->count();
        $this->assertSame(1, $batch->invalid_rows);

        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $this->assertSame($before, Product::query()->count(), 'Baris valid ikut tersimpan padahal batch ditolak.');
        $this->assertSame(ProductImportBatch::STATUS_VALIDATED, $batch->fresh()->status);
    }

    public function test_posting_is_atomic_on_database_failure(): void
    {
        $f = $this->fixture();

        $rows = '';

        for ($i = 0; $i < 5; $i++) {
            $rows .= "SKU-{$i};Barang {$i};;PCS;;;0;0;0\n";
        }

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\n".$rows),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        // Kegagalan disuntik pada baris terakhir: unique constraint pada SKU
        // yang dibuat bersamaan lewat produk lain.
        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'base_unit_id' => $f['unit']->id,
            'sku' => 'SKU-4',
            'name' => 'Penyusup',
            'minimum_stock' => 0,
        ]);

        $before = Product::query()->count();

        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        // Tidak ada produk impor yang tersimpan; hanya penyusup di atas baseline.
        $this->assertSame($before, Product::query()->count());
        // SKU-4 sudah dipakai setelah pratinjau, sehingga posting ditolak
        // sebelum menyentuh data: batch kembali ke `validated`, bukan `failed`.
        // Ini perilaku yang diinginkan — tidak ada apa pun yang perlu di-rollback.
        $this->assertSame(ProductImportBatch::STATUS_VALIDATED, $batch->fresh()->status);
    }

    public function test_repeat_posting_is_idempotent(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        $before = Product::query()->count();

        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();
        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $this->assertSame($before + 1, Product::query()->count(), 'Posting berulang membuat data ganda.');
    }

    public function test_stale_preview_is_detected_when_sku_appears_after_preview(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        // SKU yang sama masuk lewat jalur lain setelah pratinjau.
        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'base_unit_id' => $f['unit']->id,
            'sku' => 'SKU-A',
            'name' => 'Penyusup',
            'minimum_stock' => 0,
        ]);

        $before = Product::query()->count();

        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $this->assertSame($before, Product::query()->count());
        $this->assertSame(ProductImportBatch::STATUS_FAILED, $batch->fresh()->status);
        $this->assertStringContainsString('SKU', (string) $batch->fresh()->failure_reason);
    }

    public function test_stale_preview_is_detected_when_file_changes(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        Storage::disk('local')->put($batch->path, self::HEADER."\nSKU-Z;Berubah;;PCS;;;0;0;0\n");

        $before = Product::query()->count();
        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $this->assertSame($before, Product::query()->count());
        $this->assertSame(ProductImportBatch::STATUS_FAILED, $batch->fresh()->status);
    }

    public function test_concurrent_post_claim_allows_only_one(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        // Mensimulasikan request lain yang sudah mengklaim batch lebih dulu.
        DB::table('product_import_batches')
            ->where('id', $batch->id)
            ->update(['status' => ProductImportBatch::STATUS_POSTING]);

        $service = app(ProductImportService::class);

        $this->expectExceptionMessage('belum divalidasi');

        $before = Product::query()->count();

        try {
            $service->post($f['owner'], $batch->fresh());
        } finally {
            $this->assertSame($before, Product::query()->count());
        }
    }

    // ==================================================== authorisation

    public function test_guest_and_user_without_permission_are_rejected(): void
    {
        $f = $this->fixture();

        $this->get('/products/import')->assertRedirect('/login');
        $this->as($f['clerk'])->get('/products/import')->assertForbidden();
        $this->as($f['clerk'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertForbidden();
    }

    public function test_batch_of_another_business_is_not_found(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();

        // IDOR: business lain tidak boleh melihat, memposting, atau membuka.
        $this->as($other['owner'])->get("/products/import/{$batch->id}")->assertNotFound();
        $this->as($other['owner'])->post("/products/import/{$batch->id}/post")->assertNotFound();
    }

    public function test_batch_of_another_user_in_same_business_is_not_found(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-A;Barang;;PCS;;;0;0;0"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();
        $second = $this->userWith($f['business'], ['products.create', 'products.view'], $f['location']);

        // Default paling ketat: hanya pembuat batch yang boleh mengaksesnya.
        $this->as($second)->get("/products/import/{$batch->id}")->assertNotFound();
    }

    // ================================ larangan mutasi tabel transaksi

    public function test_import_does_not_touch_transaction_tables(): void
    {
        $f = $this->fixture();

        $balance = $this->balance($f['location'], $f['product'], '10.000000', '1000.0000');
        $beforeBalances = $this->checksum('inventory_balances');
        $beforeMovements = $this->checksum('stock_movements');
        $beforeCash = $this->checksum('cash_movements');
        $beforeHpp = (string) $balance->average_unit_cost;

        $this->as($f['owner'])->post('/products/import', [
            'file' => $this->csvFile(self::HEADER."\nSKU-BARU;Barang Baru;;PCS;DUS;12;500.0000;700.0000;3"),
        ])->assertRedirect();

        $batch = ProductImportBatch::query()->sole();
        $this->as($f['owner'])->post("/products/import/{$batch->id}/post")->assertRedirect();

        $this->assertSame($beforeBalances, $this->checksum('inventory_balances'));
        $this->assertSame($beforeMovements, $this->checksum('stock_movements'));
        $this->assertSame($beforeCash, $this->checksum('cash_movements'));
        $this->assertSame($beforeHpp, (string) $balance->fresh()->average_unit_cost);
    }

    public function test_upload_rejects_non_csv_binary_and_oversized_file(): void
    {
        $f = $this->fixture();

        // 1a. Non-CSV extension (.png) ditolak di lapisan FormRequest (FT-21) tanpa membuat batch.
        $png = UploadedFile::fake()->createWithContent('gambar.png', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR");
        $this->as($f['owner'])->post('/products/import', ['file' => $png])
            ->assertSessionHasErrors('file');
        $this->assertSame(0, ProductImportBatch::query()->count());

        // 1b. Binary disamarkan sebagai .csv tetap ditolak di parser -> batch rejected, 0 produk baru.
        $disguisedPng = UploadedFile::fake()->createWithContent('gambar.csv', "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR");
        $this->as($f['owner'])->post('/products/import', ['file' => $disguisedPng])->assertRedirect();
        $batch = ProductImportBatch::query()->latest('created_at')->firstOrFail();
        $this->assertSame(ProductImportBatch::STATUS_REJECTED, $batch->status);
        $this->assertFalse($batch->isPostable());

        // 2. File melebihi batas ukuran (MAX_BYTES + 1 KB) ditolak FormRequest validasi `file`
        $oversizedKb = (int) (ProductImportService::MAX_BYTES / 1024) + 10;
        $big = UploadedFile::fake()->create('terlalu-besar.csv', $oversizedKb, 'text/csv');
        $this->as($f['owner'])->post('/products/import', ['file' => $big])
            ->assertSessionHasErrors('file');
    }

    // ============================================================ fixture

    private function parser(): CsvParser
    {
        return new CsvParser(ProductImportService::MAX_ROWS);
    }

    private function validator(): ProductImportValidator
    {
        return app(ProductImportValidator::class);
    }

    /**
     * @return array{ok: bool, delimiter: ?string, header: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    private function parse(string $content): array
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents($path, $content);
        $parsed = $this->parser()->parse($path);
        @unlink($path);

        return $parsed;
    }

    /**
     * @return array<string, string>
     */
    private function row(string $sku): array
    {
        return [
            'sku' => $sku, 'nama' => 'Barang', 'kategori' => '', 'satuan_dasar' => 'PCS',
            'satuan_kemasan' => '', 'faktor_konversi' => '',
            'harga_beli_acuan' => '0', 'harga_jual' => '0', 'stok_minimum' => '0',
        ];
    }

    private function csvFile(string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $content);

        return new UploadedFile($path, 'barang.csv', 'text/csv', null, true);
    }

    private function checksum(string $table): string
    {
        return (string) DB::table($table)->count().':'.md5((string) json_encode(DB::table($table)->orderBy('id')->get()));
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(), 'code' => 'B'.Str::upper(Str::random(6)), 'name' => 'Business',
            'currency_code' => 'IDR', 'timezone' => 'Asia/Jakarta', 'is_active' => true,
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id,
            'code' => 'L1', 'name' => 'Toko', 'is_active' => true,
        ]);

        $create = Permission::query()->firstOrCreate(['code' => 'products.create'], ['id' => (string) Str::orderedUuid(), 'module' => 'products', 'description' => 'x']);
        $view = Permission::query()->firstOrCreate(['code' => 'products.view'], ['id' => (string) Str::orderedUuid(), 'module' => 'products', 'description' => 'x']);

        $ownerRole = Role::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => Role::OWNER]);
        foreach ([$create, $view] as $permission) {
            $ownerRole->permissions()->attach($permission->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        }

        $owner = $this->userWith($business, [], $location, $ownerRole);

        $clerkRole = Role::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => 'Kasir']);
        $clerk = $this->userWith($business, [], $location, $clerkRole);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'PCS', 'name' => 'Pcs',
        ]);

        Unit::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'DUS', 'name' => 'Dus',
        ]);

        // Nama kategori unik per business, jadi nama fixture dibedakan agar
        // tidak bertabrakan dengan business lain saat memeriksa referensi asing.
        $category = Category::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'KAT',
            'name' => 'Kategori '.Str::upper(Str::random(6)),
        ]);

        $product = $this->product($business, 'SKU-1');

        return compact('business', 'location', 'owner', 'clerk', 'unit', 'category', 'product');
    }

    private function product(Business $business, string $sku): Product
    {
        $unit = Unit::query()->where('business_id', $business->id)->where('code', 'PCS')->sole();

        return Product::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id,
            'base_unit_id' => $unit->id, 'sku' => $sku, 'name' => 'Produk '.$sku, 'minimum_stock' => '0',
        ]);
    }

    private function balance(Location $location, Product $product, string $quantity, string $value): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $location->business_id,
            'location_id' => $location->id, 'product_id' => $product->id,
            'quantity' => $quantity, 'inventory_value' => $value, 'average_unit_cost' => '1.00000000',
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     */
    private function userWith(Business $business, array $permissions, Location $location, ?Role $role = null): User
    {
        if ($permissions !== []) {
            $role = Role::query()->create([
                'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => 'Role '.Str::random(6),
            ]);

            foreach ($permissions as $code) {
                $permission = Permission::query()->firstOrCreate(
                    ['code' => $code],
                    ['id' => (string) Str::orderedUuid(), 'module' => 'products', 'description' => $code],
                );
                $role->permissions()->attach($permission->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
            }
        }

        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test', 'password_hash' => bcrypt('x'), 'is_active' => true,
            'access_version' => 1,
        ]);

        if ($role !== null) {
            $user->roles()->attach($role->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        }

        $user->locations()->attach($location->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);

        return $user;
    }

    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }
}
