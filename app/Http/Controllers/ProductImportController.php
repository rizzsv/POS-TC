<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Controllers\Concerns\MapsDomainErrors;
use App\Http\Requests\Import\StoreProductImportRequest;
use App\Models\Category;
use App\Models\ProductImportBatch;
use App\Models\ProductImportRow;
use App\Models\Unit;
use App\Models\User;
use App\Services\Import\ProductImportColumns;
use App\Services\Import\ProductImportService;
use App\Services\Import\ProductImportValidator;
use App\Services\RequestAccessContext;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

/**
 * Impor master barang (FT-19).
 *
 * Permukaan impor memakai halaman master barang yang sudah ada: tidak ada menu
 * baru, hanya satu bagian di halaman produk.
 *
 * Tiga pemeriksaan berlapis, seluruhnya di backend:
 * 1. Izin `products.create` lewat rute.
 * 2. Batch dicari **berdasarkan pemilik dan business**, sehingga ID batch milik
 *    pihak lain berakhir 404 — bukan 403 yang memberi tahu batch itu ada.
 * 3. `business_id` selalu dari user server, tidak pernah dari input.
 *
 * Impor bersifat per business, bukan per lokasi: master barang tidak memiliki
 * `location_id` dan Handbook tidak menyebutkannya, jadi location scope tidak
 * dipaksakan.
 */
class ProductImportController extends Controller
{
    use MapsDomainErrors;

    public function __construct(
        private readonly ProductImportService $imports,
        private readonly RequestAccessContext $access,
    ) {}

    /**
     * Halaman impor: tutorial kolom, unggahan, dan batch terakhir.
     */
    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $batch = $this->latestBatch($actor);

        return Inertia::render('products/Import', [
            'columns' => ProductImportColumns::COLUMNS,
            'max_rows' => ProductImportService::MAX_ROWS,
            'max_bytes' => ProductImportService::MAX_BYTES,
            // Presisi ditampilkan sebagai petunjuk pengisian, bukan aturan baru.
            'precision' => [
                'price' => ProductImportValidator::PRICE_SCALE,
                'quantity' => ProductImportValidator::QTY_SCALE,
            ],
            'references' => [
                'categories' => Category::query()
                    ->where('business_id', $actor->business_id)
                    ->orderBy('code')
                    ->get(['id', 'code', 'name']),
                'units' => Unit::query()
                    ->where('business_id', $actor->business_id)
                    ->orderBy('code')
                    ->get(['id', 'code', 'name']),
            ],
            'batch' => $batch === null ? null : $this->batchPayload($batch),
            'batches' => ProductImportBatch::query()
                ->where('business_id', $actor->business_id)
                ->where('uploaded_by', $actor->id)
                ->orderByDesc('created_at')
                ->limit(10)
                ->get(['id', 'original_name', 'status', 'total_rows', 'valid_rows', 'invalid_rows', 'created_at'])
                ->map(fn (ProductImportBatch $b): array => [
                    'id' => $b->id,
                    'original_name' => (string) $b->original_name,
                    'status' => $b->status,
                    'total_rows' => $b->total_rows,
                    'valid_rows' => $b->valid_rows,
                    'invalid_rows' => $b->invalid_rows,
                    'created_at' => $b->created_at?->toDateTimeString(),
                ]),
        ]);
    }

    /**
     * Mengunduh template. Hanya header, tanpa contoh data, supaya file yang
     * diunduh tidak berisiko ikut terimpor sebagai baris.
     */
    public function template(): HttpResponse
    {
        $content = ProductImportColumns::templateLine()."\r\n";

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-impor-barang.csv"',
        ]);
    }

    /**
     * Menerima berkas, menyimpannya, lalu langsung memvalidasi sebagai
     * pratinjau. Baris master tidak berubah pada langkah ini.
     */
    public function store(StoreProductImportRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $file = $request->file('file');

        if ($file === null) {
            return redirect()->route('products.import.index')
                ->withErrors(['file' => 'Pilih file CSV terlebih dahulu.']);
        }

        try {
            $batch = $this->imports->store(
                $actor,
                $file->getRealPath(),
                $file->getClientOriginalName(),
            );

            $this->imports->validate($actor, $batch);
        } catch (DomainException $e) {
            $this->fail($e, ['IMPORT_FILE_UNREADABLE' => 'file']);
        }

        return redirect()->route('products.import.show', ['batch' => $batch->id])
            ->with('status', 'File diunggah. Periksa pratinjau sebelum posting.');
    }

    /**
     * Pratinjau satu batch beserta daftar kesalahan berhalaman.
     */
    public function show(Request $request, string $batch): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $model = $this->findBatch($actor, $batch);

        $page = max(1, (int) $request->query('page', '1'));
        $perPage = 50;

        $errors = ProductImportRow::query()
            ->where('batch_id', $model->id)
            ->where('is_valid', false)
            ->orderBy('line_number')
            ->forPage($page, $perPage)
            ->get(['id', 'line_number', 'errors', 'raw'])
            ->map(static fn (ProductImportRow $row): array => [
                'id' => $row->id,
                'line' => $row->line_number,
                'errors' => $row->errors,
            ]);

        $errorCount = ProductImportRow::query()
            ->where('batch_id', $model->id)
            ->where('is_valid', false)
            ->count();

        return Inertia::render('products/ImportPreview', [
            'batch' => $this->batchPayload($model),
            'errors' => $errors,
            'error_total' => $errorCount,
            'error_page' => $page,
            'error_per_page' => $perPage,
            'samples' => ProductImportRow::query()
                ->where('batch_id', $model->id)
                ->orderBy('line_number')
                ->limit(20)
                ->get(['id', 'line_number', 'is_valid', 'raw', 'normalized'])
                ->map(static fn (ProductImportRow $row): array => [
                    'id' => $row->id,
                    'line' => $row->line_number,
                    'valid' => $row->is_valid,
                    // Nilai ditampilkan apa adanya; escape dilakukan Inertia
                    // saat dirender React.
                    'values' => $row->raw,
                ]),
        ]);
    }

    /**
     * Memposting batch. Idempoten: permintaan ulang mengembalikan hasil yang
     * sama tanpa membuat produk kedua.
     */
    public function post(Request $request, string $batch): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $model = $this->findBatch($actor, $batch);

        try {
            $this->imports->post($actor, $model);
        } catch (DomainException $e) {
            $this->fail($e, [
                'IMPORT_NOT_VALIDATED' => 'batch',
                'IMPORT_HAS_INVALID_ROWS' => 'batch',
                'IMPORT_IN_PROGRESS' => 'batch',
                'IMPORT_STALE_PREVIEW' => 'batch',
                'IMPORT_FILE_CHANGED' => 'batch',
                'IMPORT_FILE_MISSING' => 'batch',
                'IMPORT_EMPTY' => 'batch',
                'PRODUCT_SKU_DUPLICATE' => 'batch',
            ]);
        }

        return redirect()->route('products.import.show', ['batch' => $model->id])
            ->with('status', 'Impor selesai. Seluruh baris berhasil disimpan.');
    }

    /**
     * Batch hanya dicari di antara milik pemohon pada business yang sama.
     */
    private function findBatch(User $actor, string $id): ProductImportBatch
    {
        $model = ProductImportBatch::query()
            ->where('business_id', $actor->business_id)
            ->where('uploaded_by', $actor->id)
            ->find($id);

        if ($model === null) {
            abort(SymfonyResponse::HTTP_NOT_FOUND);
        }

        return $model;
    }

    private function latestBatch(User $actor): ?ProductImportBatch
    {
        return ProductImportBatch::query()
            ->where('business_id', $actor->business_id)
            ->where('uploaded_by', $actor->id)
            ->orderByDesc('created_at')
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function batchPayload(ProductImportBatch $batch): array
    {
        return [
            'id' => $batch->id,
            'original_name' => (string) $batch->original_name,
            'status' => $batch->status,
            'total_rows' => $batch->total_rows,
            'valid_rows' => $batch->valid_rows,
            'invalid_rows' => $batch->invalid_rows,
            'failure_reason' => $batch->failure_reason,
            'created_at' => $batch->created_at?->toDateTimeString(),
            'posted_at' => $batch->posted_at?->toDateTimeString(),
            'postable' => $batch->isPostable(),
        ];
    }
}
