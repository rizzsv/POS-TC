<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportFilterRequest;
use App\Jobs\GenerateReportExport;
use App\Models\Account;
use App\Models\Category;
use App\Models\ExpenseCategory;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ReportExport;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Reports\ExportService;
use App\Services\Reports\ReportCatalog;
use App\Services\Reports\ReportFilters;
use App\Services\Reports\ReportService;
use App\Services\RequestAccessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Laporan dan ekspor (FT-18).
 *
 * Tujuh kategori sesuai Handbook v2.0 halaman 10. Halaman memakai permukaan
 * laporan yang sudah ada (kartu, tabel, filter) tanpa menu utama baru.
 *
 * Tiga lapis yang tidak boleh saling menggantikan:
 *
 * 1. **Middleware** `reports.view` menolak pengguna tanpa izin baca.
 * 2. **FormRequest** memvalidasi filter ke dalam business aktor dan lokasi
 *    yang diizinkan, sehingga ID milik pihak lain gagal validasi.
 * 3. **Service** memotong kolom HPP dan laba bagi pemohon yang tidak berhak,
 *    sebelum data menyentuh payload maupun berkas.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ExportService $exports,
        private readonly RequestAccessContext $access,
    ) {}

    /**
     * Daftar laporan yang tersedia.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();
        $includeHpp = ReportFilterRequest::allowsHpp($actor);
        $reports = array_values(array_filter(
            ReportCatalog::index(),
            static fn (array $entry): bool => $includeHpp || $entry['key'] !== ReportCatalog::PROFIT,
        ));

        return Inertia::render('reports/Index', [
            'reports' => $reports,
            'can_export' => $actor->hasPermission('reports.export'),
            'exports' => $this->exportRows($actor),
            'timezone' => ReportFilters::timezoneOf($actor),
        ]);
    }

    /**
     * Satu laporan beserta baris, total, dan opsi filternya.
     */
    public function show(ReportFilterRequest $request, string $report): Response
    {
        abort_unless(ReportCatalog::has($report), 404);

        /** @var User $actor */
        $actor = $request->user();

        $filters = $request->filters();
        $capabilities = $request->capabilities();
        abort_if($report === ReportCatalog::PROFIT && ! $capabilities['include_hpp'], 403);
        $definition = ReportCatalog::definition($report);

        $data = $this->reports->run($report, $actor, $filters);

        $columns = $this->exports->visibleColumns($report, $capabilities['include_hpp']);
        $allRows = $this->exports->visibleRows($data['rows'], $columns);
        $perPage = 50;
        $totalRows = count($allRows);
        $lastPage = max(1, (int) ceil($totalRows / $perPage));
        $currentPage = max(1, min($lastPage, (int) $request->integer('page', 1)));
        $rows = array_slice($allRows, ($currentPage - 1) * $perPage, $perPage);
        $filterValues = $this->reports->filterValues($actor, $filters);

        return Inertia::render('reports/Show', [
            'report' => $report,
            'title' => $definition['title'],
            'note' => ($report === ReportCatalog::STOCK_VALUE && ! $capabilities['include_hpp'])
                ? 'Kondisi saldo persediaan saat ini, bukan saldo historis pada tanggal filter.'
                : $definition['note'],
            'location_wide_note' => $data['location_wide_note'] ?? null,
            'requires_product' => $data['requires_product'] ?? false,
            'columns' => $columns,
            'rows' => $rows,
            'pagination' => [
                'current_page' => $currentPage,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalRows,
            ],
            'totals' => $this->visibleTotals($report, $data['rows'], $actor, $filters, $capabilities['include_hpp']),
            'filters' => [
                'from' => $filters->from,
                'to' => $filters->to,
                'location' => $filters->locationId ?? '',
                'product' => $filters->extra('product') ?? '',
                'category' => $filters->extra('category') ?? '',
                'supplier' => $filters->extra('supplier') ?? '',
                'account' => $filters->extra('account') ?? '',
                'cashier' => $filters->extra('cashier') ?? '',
                'payment_method' => $filters->extra('payment_method') ?? '',
            ],
            'filter_values' => $filterValues,
            'options' => $this->filterOptions($request, $actor, $report),
            'active_filters' => $definition['filters'],
            'capabilities' => $capabilities,
            'exports' => $this->exportRows($actor),
            'timezone' => ReportFilters::timezoneOf($actor),
        ]);
    }

    /**
     * Meminta ekspor.
     *
     * Berdasarkan jumlah baris: sampai ambang, berkas dibuat dalam request ini
     * dan langsung diunduh. Di atas ambang, dibuat record antrean dan
     * pengguna menerima tautan unduhan yang muncul di daftar ekspor.
     *
     * Jumlah baris dihitung dari query, bukan dari data yang dimuat, sehingga
     * keputusan sinkron/asinkron tidak perlu membaca seluruh hasil.
     */
    public function export(ReportFilterRequest $request, string $report): RedirectResponse|StreamedResponse
    {
        abort_unless(ReportCatalog::has($report), 404);

        /** @var User $actor */
        $actor = $request->user();

        abort_unless($actor->hasPermission('reports.export'), 403);

        $filters = $request->filters();
        $format = $request->exportFormat();
        $includeHpp = ReportFilterRequest::allowsHpp($actor);
        abort_if($report === ReportCatalog::PROFIT && ! $includeHpp, 403);
        $threshold = $this->thresholdFor($format);
        $rowCount = $this->reports->rowCount($report, $actor, $filters);

        $payload = [
            'from' => $filters->from,
            'to' => $filters->to,
            'location' => $filters->locationId ?? '',
            'extra' => $filters->extra,
        ];

        if ($rowCount > $threshold) {
            $export = ReportExport::query()->create([
                'business_id' => $actor->business_id,
                'requested_by' => $actor->id,
                'report' => $report,
                'format' => $format,
                'status' => ReportExport::STATUS_QUEUED,
                'filters' => $payload,
                'disk' => 'local',
            ]);

            GenerateReportExport::dispatch($export->id, $includeHpp);

            return redirect()->route('reports.show', $this->showQuery($report, $request))
                ->with('status', "Ekspor {$rowCount} baris dijadwalkan. Berkas muncul di daftar ekspor setelah selesai.");
        }

        // Sinkron: berkas dibuat lalu diunduh sekali. Tidak disimpan sebagai
        // record antrean karena tidak ada status yang perlu dipantau.
        $export = ReportExport::query()->create([
            'business_id' => $actor->business_id,
            'requested_by' => $actor->id,
            'report' => $report,
            'format' => $format,
            'status' => ReportExport::STATUS_PROCESSING,
            'filters' => $payload,
            'disk' => 'local',
        ]);

        try {
            $result = $this->exports->write($report, $format, $actor, $filters, $includeHpp, $export->id);
        } catch (\Throwable $e) {
            $export->forceFill([
                'status' => ReportExport::STATUS_FAILED,
                'error' => mb_substr($e->getMessage(), 0, 1000),
            ])->save();

            throw $e;
        }

        $export->forceFill([
            'status' => ReportExport::STATUS_COMPLETED,
            'path' => $result['path'],
            'original_name' => $result['name'],
            'size' => $result['size'],
            'row_count' => $result['rows'],
            'completed_at' => now(),
            'expires_at' => now()->addHours((int) config('reports.expiry_hours', 24)),
        ])->save();

        return $this->exports->downloadResponse($export);
    }

    /**
     * Unduhan berkas ekspor.
     *
     * Pemeriksaan berlapis, seluruhnya di backend:
     * 1. Izin `reports.export`.
     * 2. Record dicari **berdasarkan pemohon**, sehingga ID milik pengguna lain
     *    berakhir 404 — bukan 403 yang membocorkan keberadaan berkas (anti-IDOR).
     * 3. Status harus `completed` dan belum kedaluwarsa.
     */
    public function download(Request $request, string $export): StreamedResponse|HttpResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        abort_unless($actor->hasPermission('reports.export'), 403);

        $record = ReportExport::query()
            ->where('requested_by', $actor->id)
            ->where('business_id', $actor->business_id)
            ->find($export);

        if ($record === null) {
            abort(404);
        }

        if ($record->status !== ReportExport::STATUS_COMPLETED) {
            abort(404);
        }

        if (! $record->isDownloadable()) {
            abort(410, 'Berkas ekspor sudah kedaluwarsa.');
        }

        if (! Storage::disk($record->disk)->exists((string) $record->path)) {
            abort(404);
        }

        return $this->exports->downloadResponse($record);
    }

    /**
     * Ambang sinkron untuk format yang diminta.
     *
     * CSV ditulis baris demi baris sehingga tahan lebih banyak; XLSX dan PDF
     * menyimpan seluruh hasil di memori sebelum menulis, jadi ambangnya lebih
     * rendah. Angka tiap format berasal dari pengukuran di `config/reports.php`.
     */
    private function thresholdFor(string $format): int
    {
        $thresholds = (array) config('reports.format_thresholds', []);

        return (int) ($thresholds[$format] ?? config('reports.sync_threshold', 5000));
    }

    /**
     * Total yang boleh dilihat pemohon. Total bertanda HPP disaring dengan
     * aturan yang sama dengan kolom.
     *
     * @param  array<int, array<string, string>>  $rows
     * @return array<int, array{label: string, value: string}>
     */
    private function visibleTotals(string $report, array $rows, User $actor, ReportFilters $filters, bool $includeHpp): array
    {
        if (! $includeHpp) {
            if ($report === ReportCatalog::PROFIT) {
                return [];
            }

            return array_values(array_filter(
                $this->reports->totals($report, $rows, $actor, $filters),
                static fn (array $total): bool => ! in_array($total['label'], ['Total HPP', 'Laba kotor', 'Laba operasional', 'Nilai Stok Saat Ini'], true),
            ));
        }

        return $this->reports->totals($report, $rows, $actor, $filters);
    }

    /**
     * Opsi untuk filter yang dipakai laporan. Hanya data business aktor dan
     * lokasi yang diizinkan.
     *
     * @return array<string, mixed>
     */
    private function filterOptions(ReportFilterRequest $request, User $actor, string $report): array
    {
        $definition = ReportCatalog::definition($report);
        $allowedIds = $this->access->allowedLocationIds($request, $actor);
        $options = [];

        if (in_array('location', $definition['filters'], true)) {
            $options['locations'] = Location::query()
                ->where('business_id', $actor->business_id)
                ->whereIn('id', $allowedIds)
                ->orderBy('code')
                ->get(['id', 'code', 'name']);
        }

        if (in_array('product', $definition['filters'], true)) {
            $options['products'] = Product::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('sku')
                ->limit(500)
                ->get(['id', 'sku', 'name']);
        }

        if (in_array('category', $definition['filters'], true)) {
            $options['categories'] = Category::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        if (in_array('supplier', $definition['filters'], true)) {
            $options['suppliers'] = Supplier::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        if (in_array('account', $definition['filters'], true)) {
            $options['accounts'] = Account::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('code')
                ->get(['id', 'code', 'name']);
        }

        if (in_array('cashier', $definition['filters'], true)) {
            $options['cashiers'] = User::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        if (in_array('payment_method', $definition['filters'], true)) {
            $options['payment_methods'] = PaymentMethod::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        // Laporan biaya memakai kategori biaya, bukan kategori barang.
        if ($report === ReportCatalog::EXPENSES) {
            $options['expense_categories'] = ExpenseCategory::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']);
        }

        return $options;
    }

    /**
     * Record ekspor milik pemohon, terbaru lebih dulu.
     *
     * `path` tidak pernah ikut: tautan unduhan menunjuk endpoint yang
     * memeriksa kepemilikan.
     *
     * @return array<int, array<string, mixed>>
     */
    private function exportRows(User $actor): array
    {
        $exports = ReportExport::query()
            ->where('requested_by', $actor->id)
            ->where('business_id', $actor->business_id)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['id', 'report', 'format', 'status', 'row_count', 'size', 'original_name', 'expires_at', 'created_at']);

        $rows = [];

        foreach ($exports as $e) {
            $rows[] = [
                'id' => $e->id,
                'report' => $e->report,
                'report_title' => ReportCatalog::title($e->report),
                'format' => $e->format,
                'status' => $e->status,
                'row_count' => $e->row_count,
                'size' => $e->size,
                'file_name' => $e->original_name,
                'expires_at' => $e->expires_at?->toDateTimeString(),
                'created_at' => $e->created_at?->toDateTimeString(),
                'downloadable' => $e->isDownloadable(),
            ];
        }

        return $rows;
    }

    /**
     * Query string untuk kembali ke laporan dengan filter yang sama.
     *
     * @return array<string, string>
     */
    private function showQuery(string $report, ReportFilterRequest $request): array
    {
        $query = ['report' => $report];

        foreach (['from', 'to', 'location', 'product', 'category', 'supplier', 'account', 'cashier', 'payment_method'] as $key) {
            $value = $request->input($key);

            if (is_string($value) && $value !== '') {
                $query[$key] = $value;
            }
        }

        return $query;
    }
}
