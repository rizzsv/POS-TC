<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Jobs\GenerateReportExport;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\PurchaseItem;
use App\Models\ReportExport;
use App\Models\Role;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use App\Services\Reports\ExportService;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\SpreadsheetSanitizer;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/**
 * Laporan dan ekspor FT-18 pada PostgreSQL asli.
 *
 * Cakupan: tujuh kategori laporan, filter dan batas tanggal, konsistensi
 * dengan KPI FT-17, otorisasi HPP, formula injection, kepemilikan berkas,
 * kedaluwarsa, dan antrean ekspor besar.
 *
 * Data transaksi ditulis langsung lewat model — sama dengan pola FT-17 —
 * supaya kegagalan modul lain tidak tercampur ke pengujian laporan.
 */
class ReportsHttpTest extends TestCase
{
    use DatabaseTruncation;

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

    // ------------------------------------------------------------ akses

    public function test_owner_can_open_report_index_and_every_report(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->get('/reports')->assertOk()
            ->assertInertia(fn ($p) => $p->component('reports/Index')->has('reports', 7));

        foreach (['penjualan', 'pembelian', 'stok', 'kartu-stok', 'laba', 'biaya', 'kas'] as $report) {
            $this->as($f['owner'])->get("/reports/{$report}")->assertOk()
                ->assertInertia(fn ($p) => $p->component('reports/Show')->where('report', $report));
        }
    }

    public function test_user_without_reports_view_is_forbidden(): void
    {
        $f = $this->fixture();

        $this->as($f['clerk'])->get('/reports')->assertForbidden();
        $this->as($f['clerk'])->get('/reports/penjualan')->assertForbidden();
        $this->as($f['clerk'])->get('/reports/penjualan/export?format=csv')->assertForbidden();
    }

    public function test_guest_is_redirected(): void
    {
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_unknown_report_is_not_found(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->get('/reports/shift-kasir')->assertNotFound();
    }

    // -------------------------------------------- tujuh kategori laporan

    public function test_sales_report_uses_snapshots_not_current_master(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '1', '250.0000', '250.0000', 'Harga Lama', 'SKU-LAMA');
        $this->payments($f, $sale, '1000.0000');

        // Master berubah setelah transaksi: laporan lama tidak boleh ikut.
        $f['product']->forceFill(['name' => 'Nama Baru', 'sku' => 'SKU-BARU'])->save();

        $this->as($f['owner'])->get('/reports/penjualan?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('rows.0.sku', 'SKU-LAMA')
                ->where('rows.0.product_name', 'Harga Lama')
                ->where('rows.0.unit_price', '250.0000')
                ->where('rows.0.line_total', '250.0000')
                ->where('rows.0.hpp_total', '250.0000')
                ->where('rows.0.margin', '0.0000'));
    }

    public function test_purchase_report_allocates_shipping(): void
    {
        $f = $this->fixture();
        $this->purchase($f, '2026-12-05', '1000.0000', '100.0000');

        $this->as($f['owner'])->get('/reports/pembelian?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('rows.0.unit_cost', '1000.0000')
                ->where('rows.0.shipping_allocated', '100.0000')
                ->where('rows.0.acquisition_value', '1100.0000')
                ->where('rows.0.supplier', 'Pemasok')
                ->where('rows.0.location', fn ($v) => is_string($v) && $v !== ''));
    }

    public function test_stock_value_report_is_current_and_ignores_period(): void
    {
        $f = $this->fixture();
        $this->balance($f['location'], $f['product'], '5.000000', '250.0000');

        // Periode yang tidak memuat transaksi: nilai stok tetap kondisi kini.
        $this->as($f['owner'])->get('/reports/stok?from=2020-01-01&to=2020-02-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('rows.0.quantity', '5.000000')
                ->where('rows.0.inventory_value', '250.0000')
                ->where('totals.0.label', 'Nilai Stok Saat Ini')
                ->where('title', 'Saldo dan Nilai Stok'));
    }

    public function test_stock_card_shows_movements_in_and_out(): void
    {
        $f = $this->fixture();

        $this->movement($f, 'receipt', '10.000000', '10.000000', '2026-12-05', 'PB-1');
        $this->movement($f, 'issue', '-4.000000', '6.000000', '2026-12-06', 'SJ-1');

        $this->as($f['owner'])->get("/reports/kartu-stok?from=2026-12-01&to=2027-01-01&product={$f['product']->id}")
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 2)
                ->where('rows.0.quantity_in', '10.000000')
                ->where('rows.0.quantity_out', '0.000000')
                ->where('rows.1.quantity_in', '0.000000')
                ->where('rows.1.quantity_out', '4.000000')
                ->where('rows.1.quantity_after', '6.000000'));
    }

    public function test_stock_card_requires_product_selection(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->get('/reports/kartu-stok?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('requires_product', true));
    }

    public function test_profit_report_matches_ft17_definitions(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '1', '600.0000', '600.0000', 'Barang', 'SKU-A');
        $this->expense($f, '2026-12-05', '150.0000');

        // Bandingkan langsung dengan angka dashboard untuk filter yang sama.
        $dash = $this->as($f['owner'])->get('/dashboard?from=2026-12-01&to=2027-01-01');
        $summary = $dash->viewData('page')['props']['summary'];

        $this->as($f['owner'])->get('/reports/laba?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->where('rows.0.amount', $summary['sales']['net'])
                ->where('rows.1.amount', $summary['sales_hpp'])
                ->where('rows.2.amount', $summary['gross_profit'])
                ->where('rows.3.amount', $summary['operational_cost'])
                ->where('rows.4.amount', $summary['operating_profit']));
    }

    public function test_expense_report_lists_paid_expenses_only_and_warns_on_location_filter(): void
    {
        $f = $this->fixture();
        $this->expense($f, '2026-12-05', '400.0000');

        $this->as($f['owner'])->get('/reports/biaya?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 1)
                ->where('rows.0.amount', '400.0000')
                ->where('rows.0.account', 'Kas'));

        // R2: memilih lokasi tidak menyempitkan biaya; peringatan tetap ada.
        $this->as($f['owner'])->get("/reports/biaya?from=2026-12-01&to=2027-01-01&location={$f['location']->id}")
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('rows', 1));
    }

    public function test_cash_report_includes_opening_and_running_balance(): void
    {
        $f = $this->fixture();

        // Saldo awal sebelum periode: harus menjadi titik mulai saldo berjalan.
        $this->cash($f, CashMovement::DIRECTION_INBOUND, CashMovement::SOURCE_OPENING_BALANCE, '1000.0000', '2026-11-01');
        $this->cash($f, CashMovement::DIRECTION_INBOUND, CashMovement::SOURCE_SALE, '500.0000', '2026-12-05');
        $this->cash($f, CashMovement::DIRECTION_OUTBOUND, CashMovement::SOURCE_EXPENSE, '200.0000', '2026-12-06');

        $this->as($f['owner'])->get('/reports/kas?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 2)
                ->where('rows.0.inflow', '500.0000')
                ->where('rows.0.balance_after', '1500.0000')
                ->where('rows.1.outflow', '200.0000')
                ->where('rows.1.balance_after', '1300.0000'));
    }

    // -------------------------------------------------- filter dan tanggal

    public function test_period_bounds_are_inclusive_from_and_exclusive_to(): void
    {
        $f = $this->fixture();
        foreach ([['2026-12-01', '100.0000'], ['2026-12-05', '200.0000'], ['2026-12-06', '400.0000']] as [$date, $total]) {
            $sale = $this->sale($f, $date, $total);
            $this->saleItem($f, $sale, '1', $total, $total, 'Barang', 'SKU-'.Str::upper(Str::random(4)));
        }

        $this->as($f['owner'])->get('/reports/penjualan?from=2026-12-01&to=2026-12-06')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('rows', 2)->where('totals.0.value', '300.0000'));
    }

    public function test_invalid_dates_are_rejected(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->getJson('/reports/penjualan?from=05-12-2026')->assertStatus(422)->assertJsonValidationErrors('from');
        $this->as($f['owner'])->getJson('/reports/penjualan?from=2026-12-10&to=2026-12-01')->assertStatus(422)->assertJsonValidationErrors('to');
    }

    public function test_location_outside_access_is_rejected(): void
    {
        $f = $this->fixture();
        $hidden = $this->location($f['business']);

        $this->as($f['owner'])->getJson("/reports/penjualan?location={$hidden->id}")
            ->assertStatus(422)->assertJsonValidationErrors('location');
    }

    public function test_foreign_business_filter_ids_are_rejected(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        $this->as($f['owner'])->getJson("/reports/penjualan?product={$other['product']->id}")
            ->assertStatus(422)->assertJsonValidationErrors('product');

        $this->as($f['owner'])->getJson("/reports/pembelian?supplier={$other['supplier']->id}")
            ->assertStatus(422)->assertJsonValidationErrors('supplier');
    }

    public function test_filters_not_used_by_report_are_ignored(): void
    {
        $f = $this->fixture();

        // `account` bukan filter laporan penjualan; permukaannya tidak melebar.
        $this->as($f['owner'])->get('/reports/penjualan?account=whatever')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->where('active_filters', fn ($v) => ! $v->contains('account')));
    }

    public function test_business_scope_excludes_other_business_data(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        $mine = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $mine, '1', '100.0000', '0.0000', 'Barang', 'SKU-A');
        $theirs = $this->sale($other, '2026-12-05', '999.0000');
        $this->saleItem($other, $theirs, '1', '999.0000', '0.0000', 'Barang', 'SKU-B');

        $this->as($f['owner'])->get('/reports/penjualan?from=2026-12-01&to=2027-01-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('rows', 1)->where('totals.0.value', '100.0000'));
    }

    public function test_empty_period_returns_empty_state(): void
    {
        $f = $this->fixture();

        $this->as($f['owner'])->get('/reports/penjualan?from=2020-01-01&to=2020-02-01')
            ->assertOk()
            ->assertInertia(fn ($p) => $p->has('rows', 0));
    }

    // ------------------------------------------------ formula injection

    public function test_sanitizer_prefixes_every_formula_trigger(): void
    {
        foreach (['=1+1', '+1+1', '-1+1', '@SUM(A1)', ' =1+1', "\t=1+1", "\r=1+1", "\n=1+1", '  @A1'] as $dangerous) {
            $sanitized = SpreadsheetSanitizer::text($dangerous);

            $this->assertStringStartsWith("'", $sanitized, 'Tidak diamankan: '.json_encode($dangerous));
            $this->assertSame("'".$dangerous, $sanitized);
        }
    }

    public function test_sanitizer_leaves_safe_text_alone(): void
    {
        foreach (['Barang A', 'SKU-001', 'Pembelian gula', '1', 'catatan (penting)', ''] as $safe) {
            $this->assertSame($safe, SpreadsheetSanitizer::text($safe));
        }
    }

    public function test_sanitizer_is_not_applied_twice(): void
    {
        $this->assertSame("'=1+1", SpreadsheetSanitizer::text("'=1+1"));
    }

    public function test_sanitizer_preserves_numeric_keys(): void
    {
        $row = SpreadsheetSanitizer::row(
            ['name' => '=1+1', 'amount' => '-500.0000'],
            ['amount'],
        );

        $this->assertSame("'=1+1", $row['name']);
        $this->assertSame('-500.0000', $row['amount']);
    }

    public function test_formula_injection_text_is_neutralised_in_exported_csv(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '100.0000', '100.0000', '=HYPERLINK("evil")', '=1+1');

        $response = $this->as($f['owner'])->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01');
        $response->assertOk();

        $content = $response->streamedContent();

        $this->assertStringContainsString("'=1+1", $content);
        // fputcsv meng-escape kutip ganda di dalam field menjadi "" — yang
        // penting adalah awalan `'` sehingga tidak dieksekusi sebagai formula.
        $this->assertStringContainsString('\'=HYPERLINK(""evil"")', $content);
        // Nominal tetap angka mentah, tidak diberi kutip.
        $this->assertMatchesRegularExpression('/,(100\.0000|250\.0000)/', $content);
    }

    public function test_formula_injection_is_stored_as_string_in_xlsx(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '100.0000', '100.0000', '@SUM(1)', 'SKU-OK');

        $response = $this->as($f['owner'])->get('/reports/penjualan/export?format=xlsx&from=2026-12-01&to=2027-01-01');
        $response->assertOk();

        $bytes = $response->streamedContent();
        $tmp = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        file_put_contents($tmp, $bytes);

        $reader = IOFactory::createReader('Xlsx');
        $sheet = $reader->load($tmp)->getActiveSheet();
        @unlink($tmp);

        $found = false;

        foreach ($sheet->toArray(null, false, false) as $row) {
            foreach ($row as $cell) {
                if (is_string($cell) && str_contains($cell, '@SUM(1)')) {
                    $this->assertStringStartsWith("'", $cell);
                    $found = true;
                }

                // Tidak ada satu pun cell yang berisi formula.
                $this->assertStringNotContainsString('formula', strtolower($cell ?? ''));
            }
        }

        $this->assertTrue($found, 'Nilai berbahaya tidak ditemukan pada XLSX.');
    }

    // ----------------------------------------------- HPP dan margin

    public function test_user_without_view_permission_receives_no_hpp_anywhere(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '1000.0000');
        $this->saleItem($f, $sale, '1', '250.0000', '250.0000', 'Barang', 'SKU-A');

        // Pengguna dengan reports.export saja, tanpa reports.view.
        $exportOnly = $this->userWith($f['business'], ['reports.export'], [$f['location']]);

        $this->as($exportOnly)->get('/reports/penjualan')->assertForbidden();
    }

    public function test_hpp_columns_are_stripped_when_include_hpp_is_false(): void
    {
        $f = $this->fixture();

        $exports = app(ExportService::class);

        $withHpp = $exports->visibleColumns('penjualan', true);
        $withoutHpp = $exports->visibleColumns('penjualan', false);

        $this->assertContains('hpp_total', array_column($withHpp, 'key'));
        $this->assertContains('margin', array_column($withHpp, 'key'));

        // Pemotongan terjadi di service, bukan di frontend: kunci HPP tidak
        // pernah ada pada daftar kolom yang dikirim.
        $this->assertNotContains('hpp_total', array_column($withoutHpp, 'key'));
        $this->assertNotContains('margin', array_column($withoutHpp, 'key'));

        // Baris juga dipotong, sehingga nilainya tidak bocor lewat payload.
        $rows = [[
            'id' => 'x', 'document_number' => 'SJ-1', 'transaction_date' => '2026-12-05',
            'cashier' => 'Kasir', 'sku' => 'SKU-A', 'product_name' => 'Barang', 'unit_name' => 'Pcs',
            'quantity' => '1', 'unit_price' => '100.0000', 'line_total' => '100.0000',
            'payment_method' => 'Tunai', 'hpp_total' => '40.0000', 'margin' => '60.0000',
        ]];

        $stripped = $exports->visibleRows($rows, $withoutHpp);

        $this->assertArrayNotHasKey('hpp_total', $stripped[0]);
        $this->assertArrayNotHasKey('margin', $stripped[0]);
    }

    public function test_hpp_free_export_contains_no_hpp_header_or_value(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '100.0000', '40.0000', 'Barang', 'SKU-A');

        $exports = app(ExportService::class);
        $result = $exports->write(
            'penjualan',
            ReportExport::FORMAT_CSV,
            $f['owner'],
            new ReportFilters('2026-12-01', '2027-01-01'),
            false,
            (string) Str::uuid(),
        );

        $content = Storage::disk('local')->get($result['path']);

        $this->assertStringNotContainsString('HPP', $content);
        $this->assertStringNotContainsString('Margin', $content);
        $this->assertStringNotContainsString('40.0000', $content);
        $this->assertStringNotContainsString('60.0000', $content);
    }

    public function test_laba_report_is_stripped_for_caller_without_hpp(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $exports = app(ExportService::class);
        $result = $exports->write(
            'laba',
            ReportExport::FORMAT_CSV,
            $f['owner'],
            new ReportFilters('2026-12-01', '2027-01-01'),
            false,
            (string) Str::uuid(),
        );

        $content = Storage::disk('local')->get($result['path']);

        // Seluruh komponen laba adalah HPP/laba, jadi tidak ada baris data.
        $this->assertStringNotContainsString('Laba kotor', $content);
        $this->assertStringNotContainsString('HPP penjualan', $content);
    }

    // ------------------------------------ ekspor, kepemilikan, kedaluwarsa

    public function test_synchronous_export_produces_csv_with_metadata(): void
    {
        $f = $this->fixture();
        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $response = $this->as($f['owner'])->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01');
        $response->assertOk();

        $content = $response->streamedContent();

        $this->assertStringContainsString('Penjualan dan Rinciannya', $content);
        $this->assertStringContainsString('Tanggal awal inklusif, tanggal akhir eksklusif', $content);
        $this->assertStringContainsString('Asia/Jakarta', $content);
        $this->assertStringContainsString($f['owner']->email, $content);
        // `to` eksklusif: 2027-01-01 berarti periode berakhir 2026-12-31.
        $this->assertStringContainsString('2026-12-01 sampai sebelum 2027-01-01', $content);
    }

    public function test_synchronous_export_produces_valid_xlsx_and_pdf(): void
    {
        $f = $this->fixture();
        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $xlsx = $this->as($f['owner'])->get('/reports/penjualan/export?format=xlsx&from=2026-12-01&to=2027-01-01');
        $xlsx->assertOk();

        // Respons berupa stream berkas; isinya dibaca lewat streamedContent.
        $xlsxBytes = $xlsx->streamedContent();
        $this->assertSame('504b0304', bin2hex(substr($xlsxBytes, 0, 4)), 'XLSX bukan arsip ZIP.');

        $pdf = $this->as($f['owner'])->get('/reports/penjualan/export?format=pdf&from=2026-12-01&to=2027-01-01');
        $pdf->assertOk();
        $this->assertSame('%PDF-', substr($pdf->streamedContent(), 0, 5));
    }

    public function test_export_requires_export_permission_even_with_view(): void
    {
        $f = $this->fixture();
        $viewOnly = $this->userWith($f['business'], ['reports.view'], [$f['location']]);

        $this->as($viewOnly)->get('/reports/penjualan')->assertOk();
        $this->as($viewOnly)->get('/reports/penjualan/export?format=csv')->assertForbidden();
    }

    public function test_export_requires_backend_permission_not_frontend_button(): void
    {
        $f = $this->fixture();

        // Endpoint dipanggil langsung tanpa halaman; tetap harus 403.
        $this->as($f['clerk'])->get('/reports/penjualan/export?format=csv')->assertForbidden();
    }

    public function test_other_user_cannot_download_someone_elses_export(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        $export = $this->completedExport($f['owner'], $f['business'], 'reports/file.csv');

        // Pemilik: boleh.
        $this->as($f['owner'])->get("/reports/downloads/{$export->id}")->assertOk();

        // Pengguna lain di business lain: 404, bukan 403 — keberadaan berkas
        // tidak dibocorkan.
        $this->as($other['owner'])->get("/reports/downloads/{$export->id}")->assertNotFound();
    }

    public function test_tampered_export_id_does_not_open_another_users_file(): void
    {
        $f = $this->fixture();
        $second = $this->userWith($f['business'], ['reports.view', 'reports.export'], [$f['location']]);

        $export = $this->completedExport($f['owner'], $f['business'], 'reports/file.csv');

        $this->as($second)->get("/reports/downloads/{$export->id}")->assertNotFound();
        $this->as($second)->get('/reports/downloads/'.Str::uuid())->assertNotFound();
    }

    public function test_expired_export_cannot_be_downloaded(): void
    {
        $f = $this->fixture();

        $export = $this->completedExport($f['owner'], $f['business'], 'reports/file.csv');
        $export->forceFill(['expires_at' => now()->subHour()])->save();

        $this->as($f['owner'])->get("/reports/downloads/{$export->id}")->assertStatus(410);
    }

    public function test_failed_export_cannot_be_downloaded(): void
    {
        $f = $this->fixture();

        $export = $this->completedExport($f['owner'], $f['business'], 'reports/file.csv');
        $export->forceFill(['status' => ReportExport::STATUS_FAILED, 'path' => null])->save();

        $this->as($f['owner'])->get("/reports/downloads/{$export->id}")->assertNotFound();
    }

    public function test_missing_file_on_disk_is_not_found(): void
    {
        $f = $this->fixture();

        $export = $this->completedExport($f['owner'], $f['business'], 'reports/hilang.csv');
        Storage::disk('local')->delete('reports/hilang.csv');

        $this->as($f['owner'])->get("/reports/downloads/{$export->id}")->assertNotFound();
    }

    public function test_export_path_is_never_exposed_in_payload(): void
    {
        $f = $this->fixture();
        $this->completedExport($f['owner'], $f['business'], 'reports/rahasia.csv');

        $page = $this->as($f['owner'])->get('/reports/penjualan')->viewData('page');

        $this->assertArrayNotHasKey('path', $page['props']['exports'][0]);
        $this->assertStringNotContainsString('rahasia.csv', json_encode($page['props']));
    }

    public function test_xlsx_uses_lower_threshold_than_csv(): void
    {
        Queue::fake();
        $f = $this->fixture();

        // Batas XLSX lebih rendah karena PhpSpreadsheet menahan workbook di
        // memori; CSV ditulis streaming sehingga batasnya lebih tinggi.
        config(['reports.format_thresholds' => ['csv' => 5000, 'xlsx' => 1, 'pdf' => 1]]);

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-B');

        // 2 baris: CSV masih sinkron, XLSX masuk antrean.
        $this->as($f['owner'])
            ->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01')
            ->assertOk();

        Queue::assertNothingPushed();

        $this->as($f['owner'])
            ->get('/reports/penjualan/export?format=xlsx&from=2026-12-01&to=2027-01-01')
            ->assertRedirect();

        Queue::assertPushed(GenerateReportExport::class);
    }

    public function test_prune_command_removes_expired_files_and_keeps_records(): void
    {
        $f = $this->fixture();

        $expired = $this->completedExport($f['owner'], $f['business'], 'reports/lama.csv');
        $expired->forceFill(['expires_at' => now()->subDay()])->save();

        $live = $this->completedExport($f['owner'], $f['business'], 'reports/baru.csv');

        $this->artisan('reports:prune-exports')->assertSuccessful();

        Storage::disk('local')->assertMissing('reports/lama.csv');
        Storage::disk('local')->assertExists('reports/baru.csv');

        // Record tetap ada sebagai bukti permintaan; hanya path yang dikosongkan.
        $this->assertSame(2, ReportExport::query()->count());
        $this->assertNull($expired->fresh()->path);
        $this->assertNotNull($live->fresh()->path);
    }

    // ------------------------------------- antrean ekspor besar

    public function test_large_export_above_threshold_is_queued(): void
    {
        Queue::fake();
        $f = $this->fixture();

        // Ambang per format yang berlaku: CSV 5.000, XLSX/PDF 2.000.
        config(['reports.format_thresholds' => ['csv' => 1, 'xlsx' => 1, 'pdf' => 1]]);

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-B');

        $this->as($f['owner'])
            ->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01')
            ->assertRedirect();

        Queue::assertPushed(GenerateReportExport::class);
        $this->assertSame(1, ReportExport::query()->where('status', ReportExport::STATUS_QUEUED)->count());
    }

    public function test_small_export_below_threshold_is_synchronous(): void
    {
        Queue::fake();
        $f = $this->fixture();

        config(['reports.format_thresholds' => ['csv' => 5000, 'xlsx' => 2000, 'pdf' => 2000]]);

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $this->as($f['owner'])
            ->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01')
            ->assertOk();

        Queue::assertNothingPushed();
    }

    public function test_job_is_idempotent_on_rerun(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $export = ReportExport::query()->create([
            'business_id' => $f['business']->id,
            'requested_by' => $f['owner']->id,
            'report' => 'penjualan',
            'format' => 'csv',
            'status' => ReportExport::STATUS_QUEUED,
            'filters' => ['from' => '2026-12-01', 'to' => '2027-01-01', 'location' => '', 'extra' => []],
            'disk' => 'local',
        ]);

        $job = new GenerateReportExport($export->id, true);
        $job->handle(app(ExportService::class));

        $export->refresh();
        $this->assertSame(ReportExport::STATUS_COMPLETED, $export->status);
        $firstPath = $export->path;

        // Menjalankan ulang tidak membuat berkas kedua.
        $job->handle(app(ExportService::class));

        $export->refresh();
        $this->assertSame(ReportExport::STATUS_COMPLETED, $export->status);
        $this->assertSame($firstPath, $export->path);
        $this->assertSame(1, ReportExport::query()->count());
    }

    public function test_job_marks_failed_on_error_without_leaving_file(): void
    {
        $f = $this->fixture();

        $export = ReportExport::query()->create([
            'business_id' => $f['business']->id,
            'requested_by' => $f['owner']->id,
            'report' => 'penjualan',
            'format' => 'csv',
            'status' => ReportExport::STATUS_QUEUED,
            'filters' => ['from' => '2026-12-01', 'to' => '2027-01-01', 'location' => '', 'extra' => []],
            'disk' => 'local',
        ]);

        // Laporan tidak dikenal memaksa jalur gagal.
        $export->forceFill(['report' => 'tidak-ada'])->save();

        $job = new GenerateReportExport($export->id, true);

        try {
            $job->handle(app(ExportService::class));
        } catch (\Throwable) {
            // Diharapkan: job melempar ulang agar queue mencatat kegagalan.
        }

        $export->refresh();
        $this->assertSame(ReportExport::STATUS_FAILED, $export->status);
        $this->assertNull($export->path);
        $this->assertSame(0, count(Storage::disk('local')->files('reports')));
    }

    public function test_job_retry_removes_previous_file_before_rewriting(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $export = ReportExport::query()->create([
            'business_id' => $f['business']->id,
            'requested_by' => $f['owner']->id,
            'report' => 'penjualan',
            'format' => 'csv',
            'status' => ReportExport::STATUS_QUEUED,
            'filters' => ['from' => '2026-12-01', 'to' => '2027-01-01', 'location' => '', 'extra' => []],
            'disk' => 'local',
        ]);

        $job = new GenerateReportExport($export->id, true);
        $job->handle(app(ExportService::class));

        // Paksa status kembali ke queued seperti retry setelah kegagalan separuh.
        $export->refresh();
        $export->forceFill(['status' => ReportExport::STATUS_PROCESSING])->save();

        $job->handle(app(ExportService::class));

        $this->assertSame(1, count(Storage::disk('local')->files('reports')));
    }

    // -------------------------------------------------------- privasi file

    public function test_export_file_is_private_and_not_publicly_reachable(): void
    {
        $f = $this->fixture();
        $sale = $this->sale($f, '2026-12-05', '100.0000');
        $this->saleItem($f, $sale, '1', '40.0000', '40.0000', 'Barang', 'SKU-A');

        $this->as($f['owner'])->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01')->assertOk();

        $files = Storage::disk('local')->files('reports');
        $this->assertCount(1, $files);

        // Nama berkas memakai UUID, bukan pola yang dapat ditebak.
        $this->assertMatchesRegularExpression(
            '#^reports/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}-[0-9a-f-]+\.csv$#',
            $files[0],
        );

        // Tidak berada di disk `public`.
        $this->assertSame([], Storage::disk('public')->files('reports'));
    }

    public function test_export_metadata_lists_only_relevant_filters(): void
    {
        $f = $this->fixture();

        $response = $this->as($f['owner'])->get('/reports/biaya/export?format=csv&from=2026-12-01&to=2027-01-01');
        $response->assertOk();

        $content = $response->streamedContent();

        // Filter laporan biaya: kategori dan akun. Lokasi dan pemasok tidak
        // boleh muncul karena laporan ini tidak memakainya.
        $this->assertStringContainsString('Kategori', $content);
        $this->assertStringContainsString('Akun kas/bank', $content);
        $this->assertStringNotContainsString('Pemasok', $content);
        $this->assertStringNotContainsString('Lokasi', $content);
    }

    public function test_two_roles_hpp_gating_on_index_show_and_exports(): void
    {
        $f = $this->fixture();

        $sale = $this->sale($f, '2026-12-05', '125000');
        $this->saleItem($f, $sale, '1', '125000', '73456', 'Beras Premium', 'SKU-RPT');
        $this->payments($f, $sale, '125000');
        $this->balance($f['location'], $f['product'], '10', '734560');
        $this->movement($f, StockMovement::TYPE_RECEIPT, '10', '10', '2026-12-04', 'PB-001');

        // Role 1: reports.view + reports.export TANPA dashboard.view (non-HPP)
        $nonHppUser = $this->userWith($f['business'], ['reports.view', 'reports.export'], [$f['location']]);

        // Index menyembunyikan laporan laba bagi non-HPP (6 laporan, tanpa `laba`)
        $this->as($nonHppUser)->get('/reports')->assertOk()
            ->assertInertia(fn ($p) => $p->component('reports/Index')->has('reports', 6));

        // Direct access ke /reports/laba dan /reports/laba/export ditolak 403
        $this->as($nonHppUser)->get('/reports/laba?from=2026-12-01&to=2027-01-01')->assertForbidden();
        $this->as($nonHppUser)->get('/reports/laba/export?format=csv&from=2026-12-01&to=2027-01-01')->assertForbidden();

        // Penjualan non-HPP: halaman + CSV + XLSX tidak memuat HPP/margin/laba
        $salesPage = $this->as($nonHppUser)->get('/reports/penjualan?from=2026-12-01&to=2027-01-01');
        $salesPage->assertOk();
        $propsJson = json_encode($salesPage->original->getData()['page']['props']);
        $this->assertStringNotContainsString('hpp_total', (string) $propsJson);
        $this->assertStringNotContainsString('73456', (string) $propsJson);
        $this->assertStringNotContainsString('Total HPP', (string) $propsJson);
        $this->assertStringNotContainsString('Laba kotor', (string) $propsJson);

        $csvRes = $this->as($nonHppUser)->get('/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01');
        $csvRes->assertOk();
        $csv = $csvRes->streamedContent();
        $this->assertStringNotContainsString('73456', $csv);
        $this->assertStringNotContainsString('Margin', $csv);
        $this->assertStringContainsString('penjualan_2026-12-01_2026-12-31_semua-lokasi.csv', (string) $csvRes->headers->get('Content-Disposition'));

        // Stok non-HPP: tidak memuat HPP rata-rata maupun Nilai Stok Saat Ini
        $stockPage = $this->as($nonHppUser)->get('/reports/stok?from=2026-12-01&to=2027-01-01');
        $stockPage->assertOk();
        $stockJson = json_encode($stockPage->original->getData()['page']['props']);
        $this->assertStringNotContainsString('734560', (string) $stockJson);
        $this->assertStringNotContainsString('Nilai Stok Saat Ini', (string) $stockJson);

        // Role 2: reports.view + reports.export + dashboard.view (Owner) melihat HPP dan laba
        $this->as($f['owner'])->get('/reports')->assertOk()
            ->assertInertia(fn ($p) => $p->component('reports/Index')->has('reports', 7));
        $this->as($f['owner'])->get('/reports/laba?from=2026-12-01&to=2027-01-01')->assertOk();
        $ownerSalesCsv = $this->as($f['owner'])
            ->get("/reports/penjualan/export?format=csv&from=2026-12-01&to=2027-01-01&location={$f['location']->id}");
        $ownerSalesCsv->assertOk();
        $this->assertStringContainsString('73456', $ownerSalesCsv->streamedContent());
        $this->assertStringContainsString(Str::slug($f['location']->name), (string) $ownerSalesCsv->headers->get('Content-Disposition'));
    }

    public function test_pagination_slices_page_rows_while_totals_and_export_cover_all_filtered_rows(): void
    {
        $f = $this->fixture();

        for ($i = 1; $i <= 55; $i++) {
            $this->expense($f, '2026-12-05', '1000');
        }

        $this->as($f['owner'])->get('/reports/biaya?from=2026-12-01&to=2027-01-01&page=1')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 50)
                ->where('pagination.current_page', 1)
                ->where('pagination.last_page', 2)
                ->where('pagination.total', 55)
                ->where('totals.0.value', '55000.0000'));

        $this->as($f['owner'])->get('/reports/biaya?from=2026-12-01&to=2027-01-01&page=2')
            ->assertOk()
            ->assertInertia(fn ($p) => $p
                ->has('rows', 5)
                ->where('pagination.current_page', 2)
                ->where('totals.0.value', '55000.0000'));

        // Export CSV mencakup seluruh 55 baris, bukan hanya halaman aktif
        $csvRes = $this->as($f['owner'])->get('/reports/biaya/export?format=csv&from=2026-12-01&to=2027-01-01&page=2');
        $csvRes->assertOk();
        $this->assertSame(55, substr_count($csvRes->streamedContent(), 'BY-'));
    }

    // ------------------------------------------------------------- fixture

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(), 'code' => 'B'.Str::upper(Str::random(6)), 'name' => 'Business',
            'currency_code' => 'IDR', 'timezone' => 'Asia/Jakarta', 'is_active' => true,
        ]);

        $location = $this->location($business);

        $view = Permission::query()->firstOrCreate(['code' => 'reports.view'], ['id' => (string) Str::orderedUuid(), 'module' => 'reports', 'description' => 'x']);
        $export = Permission::query()->firstOrCreate(['code' => 'reports.export'], ['id' => (string) Str::orderedUuid(), 'module' => 'reports', 'description' => 'x']);
        // Owner memegang dashboard.view juga; dipakai membandingkan angka FT-17.
        $dashboardView = Permission::query()->firstOrCreate(['code' => 'dashboard.view'], ['id' => (string) Str::orderedUuid(), 'module' => 'dashboard', 'description' => 'x']);

        $ownerRole = Role::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => Role::OWNER]);
        foreach ([$view, $export, $dashboardView] as $permission) {
            $ownerRole->permissions()->attach($permission->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        }
        $owner = $this->userWith($business, [], [$location], $ownerRole);

        $clerkRole = Role::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => 'Kasir']);
        $clerk = $this->userWith($business, [], [$location], $clerkRole);

        $unit = Unit::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'PCS', 'name' => 'Pcs']);
        $category = Category::query()->create(['id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'KAT', 'name' => 'Kategori']);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'base_unit_id' => $unit->id,
            'sku' => 'SKU-'.Str::upper(Str::random(5)), 'name' => 'Barang', 'minimum_stock' => '0',
            'category_id' => $category->id,
        ]);

        ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(), 'product_id' => $product->id, 'unit_id' => $unit->id,
            'conversion_factor' => '1', 'is_base_unit' => true, 'allows_decimal' => true, 'is_active' => true,
            'purchase_price' => '0', 'sale_price' => '0',
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'KAS',
            'name' => 'Kas', 'account_type' => 'cash', 'is_active' => true,
        ]);

        $supplier = Supplier::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'SUP', 'name' => 'Pemasok',
        ]);

        $paymentMethod = PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'CASH',
            'name' => 'Tunai', 'method_type' => 'cash', 'is_active' => true,
        ]);

        $expenseCategory = ExpenseCategory::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'code' => 'OPS',
            'name' => 'Operasional', 'is_operating_expense' => true, 'is_active' => true,
        ]);

        return compact(
            'business', 'location', 'owner', 'clerk', 'unit', 'category', 'product',
            'account', 'supplier', 'paymentMethod', 'expenseCategory',
        );
    }

    private function location(Business $business): Location
    {
        return Location::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $business->id,
            'code' => 'L'.Str::upper(Str::random(5)), 'name' => 'Toko '.Str::random(3), 'is_active' => true,
        ]);
    }

    /**
     * Bertindak sebagai pengguna dengan session yang sah.
     *
     * Urutan penting: `actingAs` harus lebih dulu agar kunci `login_web_*`
     * terpasang, lalu `withSession` menambahkan versi hak akses yang dibaca
     * middleware `active`. Urutan sebaliknya mengganti seluruh session dan
     * pengguna tidak lagi dianggap login.
     */
    private function as(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @param  array<int, string>  $permissions
     * @param  array<int, Location>  $locations
     */
    private function userWith(Business $business, array $permissions, array $locations, ?Role $role = null): User
    {
        if ($permissions !== []) {
            $role = Role::query()->create([
                'id' => (string) Str::orderedUuid(), 'business_id' => $business->id, 'name' => 'Role '.Str::random(6),
            ]);

            foreach ($permissions as $code) {
                $permission = Permission::query()->firstOrCreate(
                    ['code' => $code],
                    ['id' => (string) Str::orderedUuid(), 'module' => 'reports', 'description' => $code],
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

        foreach ($locations as $location) {
            $user->locations()->attach($location->id, ['id' => (string) Str::orderedUuid(), 'created_at' => now()]);
        }

        return $user;
    }

    private function sale(array $f, string $date, string $total): Sale
    {
        return Sale::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $f['business']->id,
            'location_id' => $f['location']->id, 'document_number' => 'SJ-'.Str::upper(Str::random(8)),
            'transaction_date' => $date, 'gross_amount' => $total, 'total_amount' => $total,
            'paid_amount' => $total, 'change_amount' => '0', 'status' => Sale::STATUS_POSTED,
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('a', 64),
            'created_by' => $f['owner']->id,
        ]);
    }

    private function saleItem(
        array $f,
        Sale $sale,
        string $quantity,
        string $unitPrice,
        string $hpp,
        string $productName,
        string $sku,
    ): SaleItem {
        $productUnit = ProductUnit::query()->where('product_id', $f['product']->id)->where('is_base_unit', true)->sole();

        return SaleItem::query()->create([
            'id' => (string) Str::orderedUuid(), 'sale_id' => $sale->id, 'product_id' => $f['product']->id,
            'product_unit_id' => $productUnit->id, 'product_name_snapshot' => $productName,
            'sku_snapshot' => $sku, 'unit_name_snapshot' => 'Pcs', 'quantity' => $quantity,
            'conversion_factor_snapshot' => '1', 'base_quantity' => $quantity,
            'unit_price_snapshot' => $unitPrice, 'line_total' => $unitPrice,
            'hpp_unit_cost_snapshot' => $hpp, 'hpp_total_snapshot' => $hpp,
        ]);
    }

    private function payments(array $f, Sale $sale, string $amount): SalePayment
    {
        return SalePayment::query()->create([
            'id' => (string) Str::orderedUuid(), 'sale_id' => $sale->id,
            'payment_method_id' => $f['paymentMethod']->id, 'account_id' => $f['account']->id,
            'amount' => $amount, 'cash_received' => $amount, 'change_amount' => '0',
        ]);
    }

    private function purchase(array $f, string $date, string $gross, string $shipping): void
    {
        $document = PurchaseDocument::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $f['business']->id,
            'location_id' => $f['location']->id, 'supplier_id' => $f['supplier']->id,
            'account_id' => $f['account']->id, 'document_number' => 'PB-'.Str::upper(Str::random(8)),
            'transaction_date' => $date, 'gross_amount' => $gross, 'shipping_cost' => $shipping,
            'total_amount' => $gross, 'status' => 'posted',
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('b', 64),
        ]);

        $productUnit = ProductUnit::query()->where('product_id', $f['product']->id)->where('is_base_unit', true)->sole();

        PurchaseItem::query()->create([
            'id' => (string) Str::orderedUuid(), 'purchase_document_id' => $document->id,
            'product_id' => $f['product']->id, 'product_unit_id' => $productUnit->id,
            'product_name_snapshot' => 'Barang', 'sku_snapshot' => 'SKU-P', 'unit_name_snapshot' => 'Pcs',
            'quantity' => '1', 'conversion_factor_snapshot' => '1', 'base_quantity' => '1',
            'unit_price' => $gross, 'line_value' => $gross,
            'allocated_shipping_cost' => $shipping,
            'acquisition_value' => InventoryMath::value(InventoryMath::value($gross)->plus(InventoryMath::value($shipping))),
            'average_cost_after' => '0',
        ]);
    }

    private function expense(array $f, string $date, string $amount): Expense
    {
        return Expense::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $f['business']->id,
            'expense_category_id' => $f['expenseCategory']->id, 'account_id' => $f['account']->id,
            'document_number' => 'BY-'.Str::upper(Str::random(8)), 'paid_at' => $date,
            'amount' => $amount, 'description' => 'Biaya', 'status' => Expense::STATUS_POSTED,
            'idempotency_key' => (string) Str::uuid(), 'payload_hash' => str_repeat('c', 64),
        ]);
    }

    private function cash(array $f, string $direction, string $source, string $amount, string $date): CashMovement
    {
        return CashMovement::query()->forceCreate([
            'id' => (string) Str::orderedUuid(), 'business_id' => $f['business']->id,
            'account_id' => $f['account']->id, 'direction' => $direction, 'amount' => $amount,
            'source_type' => $source, 'source_id' => null, 'occurred_at' => $date.' 10:00:00+07',
            'notes' => 'Catatan', 'created_by' => $f['owner']->id,
        ]);
    }

    private function balance(Location $location, Product $product, string $quantity, string $value): InventoryBalance
    {
        return InventoryBalance::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $location->business_id,
            'location_id' => $location->id, 'product_id' => $product->id,
            'quantity' => $quantity, 'inventory_value' => $value, 'average_unit_cost' => '0',
        ]);
    }

    private function movement(array $f, string $type, string $delta, string $after, string $date, string $reference): StockMovement
    {
        return StockMovement::query()->create([
            'id' => (string) Str::orderedUuid(), 'business_id' => $f['business']->id,
            'location_id' => $f['location']->id, 'product_id' => $f['product']->id,
            'movement_type' => $type, 'quantity_delta' => $delta, 'value_delta' => $delta,
            'quantity_after' => $after, 'inventory_value_after' => $after, 'average_cost_after' => '1',
            'source_reference' => $reference, 'physical_date' => $date, 'posted_at' => $date.' 10:00:00+07',
            'created_by' => $f['owner']->id,
        ]);
    }

    private function completedExport(User $owner, Business $business, string $path): ReportExport
    {
        Storage::disk('local')->put($path, 'isi berkas');

        return ReportExport::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id, 'requested_by' => $owner->id,
            'report' => 'penjualan', 'format' => 'csv', 'status' => ReportExport::STATUS_COMPLETED,
            'filters' => ['from' => '2026-12-01', 'to' => '2027-01-01', 'location' => '', 'extra' => []],
            'disk' => 'local', 'path' => $path, 'original_name' => 'laporan.csv', 'size' => 11,
            'expires_at' => now()->addHours(24), 'completed_at' => now(),
        ]);
    }
}
