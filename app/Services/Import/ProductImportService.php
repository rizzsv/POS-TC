<?php

namespace App\Services\Import;

use App\Exceptions\DomainException;
use App\Models\ProductImportBatch;
use App\Models\ProductImportRow;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Impor master barang (FT-19).
 *
 * Tiga langkah dengan aturan yang berbeda, dan sengaja dipisah:
 *
 * 1. **Upload** — menyimpan file di disk privat dengan nama buatan sistem dan
 *    menghitung hash isinya. Hash inilah yang membuat posting hanya mungkin
 *    atas file yang benar-benar dipreview.
 * 2. **Validate (preview)** — mem-parse dan menilai seluruh baris lewat satu
 *    validator. Hanya membaca tabel master, tidak menulis.
 * 3. **Post** — mengklaim batch secara atomik, memvalidasi ulang terhadap
 *    kondisi database saat ini, lalu menulis seluruh produk dalam satu
 *    transaksi.
 *
 * **Posting tidak pernah parsial.** Satu baris gagal berarti seluruh batch
 * batal, termasuk produk yang sudah ditulis pada transaksi yang sama.
 *
 * **Impor tidak menyentuh transaksi.** Tidak ada penulisan ke inventory
 * balance, stock movement, HPP, maupun cash movement: service ini hanya
 * memanggil `ProductService`, yang tidak mengenal tabel transaksi.
 */
class ProductImportService
{
    /**
     * Batas baris per batch.
     *
     * Perlu angka agar satu unggahan tidak dapat menghabiskan memori atau
     * waktu request tanpa batas. 5.000 dipilih karena satu batch ditulis
     * dalam satu transaksi; di atas itu risiko transaksi panjang lebih besar
     * daripada manfaatnya, dan impor dapat dipecah menjadi beberapa file.
     * Angka ini perilaku produk, bukan batas teknis database.
     */
    public const MAX_ROWS = 5000;

    /**
     * Ukuran unggahan maksimum dalam byte.
     *
     * 5.000 baris × ~120 byte = ~600 KB; 5 MB memberi ruang lega untuk
     * deskripsi panjang sekaligus menolak file yang jelas bukan template.
     */
    public const MAX_BYTES = 5 * 1024 * 1024;

    public function __construct(
        private readonly CsvParser $parser,
        private readonly ProductImportValidator $validator,
        private readonly ProductService $products,
    ) {}

    /**
     * Menyimpan file unggahan sebagai batch baru.
     *
     * Nama simpanan dibuat sistem (UUID), nama asli hanya metadata yang sudah
     * dibersihkan. Ini mencegah nama file pengguna menjadi path atau memuat
     * karakter yang bermakna bagi filesystem.
     */
    public function store(User $actor, string $path, string $originalName): ProductImportBatch
    {
        $content = file_get_contents($path);

        if ($content === false) {
            throw new DomainException('File tidak dapat dibaca.', 'IMPORT_FILE_UNREADABLE', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $hash = hash('sha256', $content);

        $stored = 'imports/'.Str::uuid()->toString().'.csv';
        Storage::disk('local')->put($stored, $content);

        return ProductImportBatch::query()->create([
            'business_id' => $actor->business_id,
            'uploaded_by' => $actor->id,
            'original_name' => $this->cleanName($originalName),
            'disk' => 'local',
            'path' => $stored,
            'content_hash' => $hash,
            'status' => ProductImportBatch::STATUS_UPLOADED,
        ]);
    }

    /**
     * Mem-parse dan menilai batch, menyimpan hasilnya, lalu menandai
     * `validated`.
     *
     * Idempoten terhadap isi: menjalankan ulang mem-parse ulang file dan
     * mengganti baris lama, sehingga preview selalu mencerminkan kondisi
     * database saat ini.
     *
     * @return array{batch: ProductImportBatch, rows: array<int, ProductImportRow>, summary: array{total: int, valid: int, invalid: int}, structural: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    public function validate(User $actor, ProductImportBatch $batch): array
    {
        $parsed = $this->parseStored($batch);

        if (! $parsed['ok'] && $parsed['rows'] === []) {
            $batch->forceFill([
                'status' => ProductImportBatch::STATUS_REJECTED,
                'total_rows' => 0,
                'valid_rows' => 0,
                'invalid_rows' => 0,
                'failure_reason' => $parsed['errors'][0]['message'] ?? 'File tidak dapat dibaca.',
                'validated_at' => now(),
            ])->save();

            return [
                'batch' => $batch,
                'rows' => [],
                'summary' => ['total' => 0, 'valid' => 0, 'invalid' => 0],
                'structural' => $parsed['errors'],
            ];
        }

        $outcome = $this->validator->validate($actor, $parsed['rows']);

        // Kesalahan struktural (mis. jumlah kolom) diperlakukan sebagai baris
        // tidak valid, bukan alasan membuang seluruh file: baris lain tetap
        // dapat ditinjau pengguna.
        $structuralByLine = [];

        foreach ($parsed['errors'] as $error) {
            $structuralByLine[$error['line']][] = $error;
        }

        $rows = [];

        foreach ($outcome['rows'] as $row) {
            $errors = array_merge($row['errors'], $structuralByLine[$row['line']] ?? []);
            $isValid = $errors === [];

            $rows[] = [
                'batch_id' => $batch->id,
                'line_number' => $row['line'],
                'raw' => $row['values'],
                'normalized' => $isValid ? $row['normalized'] : null,
                'is_valid' => $isValid,
                'errors' => $errors,
            ];
        }

        $valid = count(array_filter($rows, static fn (array $r): bool => $r['is_valid']));
        $invalid = count($rows) - $valid;

        DB::transaction(function () use ($batch, $rows, $valid, $invalid): void {
            ProductImportRow::query()->where('batch_id', $batch->id)->delete();

            foreach (array_chunk($rows, 500) as $chunk) {
                ProductImportRow::query()->insert(array_map(
                    static fn (array $row): array => [
                        'id' => (string) Str::uuid(),
                        'batch_id' => $row['batch_id'],
                        'line_number' => $row['line_number'],
                        'raw' => json_encode($row['raw'], JSON_THROW_ON_ERROR),
                        'normalized' => $row['normalized'] === null ? null : json_encode($row['normalized'], JSON_THROW_ON_ERROR),
                        'is_valid' => $row['is_valid'],
                        'errors' => json_encode($row['errors'], JSON_THROW_ON_ERROR),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ],
                    $chunk,
                ));
            }

            $batch->forceFill([
                'status' => ProductImportBatch::STATUS_VALIDATED,
                'total_rows' => count($rows),
                'valid_rows' => $valid,
                'invalid_rows' => $invalid,
                'failure_reason' => null,
                'validated_at' => now(),
            ])->save();
        });

        $batch->refresh();

        return [
            'batch' => $batch,
            'rows' => ProductImportRow::query()->where('batch_id', $batch->id)->orderBy('line_number')->get()->all(),
            'summary' => ['total' => $batch->total_rows, 'valid' => $batch->valid_rows, 'invalid' => $batch->invalid_rows],
            'structural' => $parsed['errors'],
        ];
    }

    /**
     * Memposting batch.
     *
     * Urutan yang dijaga:
     *
     * 1. **Klaim atomik** — conditional UPDATE `validated → posting`. Dua
     *    request bersamaan: hanya satu yang mendapat row count 1. Ini
     *    idempotency di level database, bukan pemeriksaan status biasa.
     * 2. **Validasi ulang** terhadap kondisi database saat ini. Preview yang
     *    sudah basi (SKU sekarang dipakai, kategori berubah) ditolak dengan
     *    pesan agar preview diulang.
     * 3. **Penulisan** seluruh produk di dalam satu transaksi, urut SKU
     *    ternormalisasi agar urutan insert deterministik.
     *
     * Batch yang sudah `posted` mengembalikan dirinya tanpa efek baru.
     */
    public function post(User $actor, ProductImportBatch $batch): ProductImportBatch
    {
        if ($batch->status === ProductImportBatch::STATUS_POSTED) {
            return $batch;
        }

        if ($batch->status !== ProductImportBatch::STATUS_VALIDATED) {
            throw new DomainException(
                'Batch belum divalidasi. Lakukan pratinjau terlebih dahulu.',
                'IMPORT_NOT_VALIDATED',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if ($batch->invalid_rows > 0) {
            throw new DomainException(
                'Batch masih memiliki baris tidak valid. Seluruh baris harus valid sebelum posting.',
                'IMPORT_HAS_INVALID_ROWS',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        // Klaim atomik: hanya satu request yang berhasil memindahkan status.
        $claimed = ProductImportBatch::query()
            ->whereKey($batch->id)
            ->where('status', ProductImportBatch::STATUS_VALIDATED)
            ->update([
                'status' => ProductImportBatch::STATUS_POSTING,
                'posting_started_at' => now(),
                'updated_at' => now(),
            ]);

        if ($claimed === 0) {
            // Kalah balapan, atau sudah diposting request lain.
            $batch->refresh();

            if ($batch->status === ProductImportBatch::STATUS_POSTED) {
                return $batch;
            }

            throw new DomainException(
                'Batch sedang diposting oleh permintaan lain. Tunggu lalu muat ulang.',
                'IMPORT_IN_PROGRESS',
                Response::HTTP_CONFLICT,
            );
        }

        $batch->refresh();

        $rows = ProductImportRow::query()
            ->where('batch_id', $batch->id)
            ->orderBy('line_number')
            ->get();

        if ($rows->isEmpty()) {
            $this->markFailed($batch, 'Batch tidak memiliki baris.');

            throw new DomainException('Batch tidak memiliki baris.', 'IMPORT_EMPTY', Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        try {
            $this->assertFileUnchanged($batch);

            DB::transaction(function () use ($actor, $rows): void {
                // Validasi ulang dengan kondisi database saat ini; hasil
                // preview tidak dipercaya apa adanya.
                $payload = $rows->map(static fn (ProductImportRow $row): array => [
                    'line' => $row->line_number,
                    'values' => [],
                    'normalized' => $row->normalized,
                ])->all();

                $this->assertStillValid($actor, $payload);

                $this->writeProducts($actor, $payload);
            });
        } catch (DomainException $e) {
            $this->markFailed($batch, $e->getMessage());

            throw $e;
        } catch (Throwable $e) {
            $this->markFailed($batch, 'Impor gagal dan seluruh perubahan dibatalkan.');

            throw $e;
        }

        // Penulisan status sukses sengaja di luar transaksi data: bila update
        // ini gagal, data sudah tersimpan dan batch tidak boleh tampak gagal.
        $batch->forceFill([
            'status' => ProductImportBatch::STATUS_POSTED,
            'posted_at' => now(),
            'failure_reason' => null,
        ])->save();

        return $batch->refresh();
    }

    /**
     * Memastikan file yang akan diposting identik dengan yang dipreview.
     */
    private function assertFileUnchanged(ProductImportBatch $batch): void
    {
        $disk = Storage::disk($batch->disk);

        if (! $disk->exists($batch->path)) {
            throw new DomainException(
                'File impor tidak ditemukan. Unggah ulang dan lakukan pratinjau.',
                'IMPORT_FILE_MISSING',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $hash = hash('sha256', (string) $disk->get($batch->path));

        if (! hash_equals($batch->content_hash, $hash)) {
            throw new DomainException(
                'Isi file berubah sejak pratinjau. Lakukan pratinjau ulang.',
                'IMPORT_FILE_CHANGED',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }

    /**
     * Validasi ulang hasil parse terhadap kondisi database sekarang.
     *
     * Yang diperiksa ulang hanya keadaan database, karena isi baris sudah
     * dinilai oleh validator yang sama saat pratinjau dan sudah diikat oleh
     * hash file. Memvalidasi ulang aturan field akan mengulang pekerjaan yang
     * sama; yang dapat berubah antara pratinjau dan posting adalah referensi
     * dan keunikan SKU.
     *
     * @param  array<int, array{line: int, values: array<string, string>, normalized: ?array<string, string>}>  $payload
     */
    private function assertStillValid(User $actor, array $payload): void
    {
        foreach ($payload as $row) {
            if (! is_array($row['normalized'])) {
                throw new DomainException(
                    'Baris '.$row['line'].' tidak memiliki hasil validasi. Lakukan pratinjau ulang.',
                    'IMPORT_STALE_PREVIEW',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
        }

        $this->assertReferencesStillValid($actor, $payload);
        $this->assertSkusStillFree($actor, $payload);
    }

    /**
     * Memastikan kategori dan satuan pada hasil normalisasi masih ada.
     *
     * @param  array<int, array{line: int, values: array<string, string>, normalized: ?array<string, string>}>  $payload
     */
    private function assertReferencesStillValid(User $actor, array $payload): void
    {
        $categoryIds = [];
        $unitIds = [];

        foreach ($payload as $row) {
            $normalized = $row['normalized'] ?? [];

            if (($normalized['category_id'] ?? '') !== '') {
                $categoryIds[] = $normalized['category_id'];
            }

            if (($normalized['base_unit_id'] ?? '') !== '') {
                $unitIds[] = $normalized['base_unit_id'];
            }

            if (($normalized['pack_unit_id'] ?? '') !== '') {
                $unitIds[] = $normalized['pack_unit_id'];
            }
        }

        if ($categoryIds !== []) {
            $found = DB::table('categories')
                ->where('business_id', $actor->business_id)
                ->whereIn('id', array_unique($categoryIds))
                ->count();

            if ($found !== count(array_unique($categoryIds))) {
                throw new DomainException(
                    'Kategori berubah sejak pratinjau. Lakukan pratinjau ulang.',
                    'IMPORT_STALE_PREVIEW',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
        }

        if ($unitIds !== []) {
            $found = DB::table('units')
                ->where('business_id', $actor->business_id)
                ->whereIn('id', array_unique($unitIds))
                ->count();

            if ($found !== count(array_unique($unitIds))) {
                throw new DomainException(
                    'Satuan berubah sejak pratinjau. Lakukan pratinjau ulang.',
                    'IMPORT_STALE_PREVIEW',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }
        }
    }

    /**
     * Memastikan SKU pada batch masih bebas pada kondisi database sekarang.
     *
     * @param  array<int, array{line: int, values: array<string, string>, normalized: ?array<string, string>}>  $payload
     */
    private function assertSkusStillFree(User $actor, array $payload): void
    {
        $skus = [];

        foreach ($payload as $row) {
            $sku = $row['normalized']['sku'] ?? '';

            if ($sku !== '') {
                $skus[] = $sku;
            }
        }

        if ($skus === []) {
            return;
        }

        $existing = DB::table('products')
            ->where('business_id', $actor->business_id)
            ->whereIn('sku', $skus)
            ->limit(1)
            ->value('sku');

        if ($existing !== null) {
            throw new DomainException(
                "SKU \"{$existing}\" sudah dipakai produk lain. Lakukan pratinjau ulang.",
                'IMPORT_STALE_PREVIEW',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }

    /**
     * Menulis produk lewat `ProductService` — service FT-02, bukan insert
     * langsung — dengan urutan SKU deterministik.
     *
     * Urutan penting: dua impor bersamaan dengan SKU yang sama akan mencoba
     * mengunci baris pada urutan yang sama, sehingga salah satunya menunggu
     * alih-alih saling mengunci.
     *
     * @param  array<int, array{line: int, values: array<string, string>, normalized: ?array<string, string>}>  $payload
     */
    private function writeProducts(User $actor, array $payload): void
    {
        $items = [];

        foreach ($payload as $row) {
            $normalized = $row['normalized'];
            $items[] = ['line' => $row['line'], 'data' => $normalized];
        }

        usort($items, static fn (array $a, array $b): int => strcmp($a['data']['sku'], $b['data']['sku']));

        foreach (array_chunk($items, 200) as $chunk) {
            foreach ($chunk as $item) {
                $data = $item['data'];

                $product = $this->products->create($actor, [
                    'category_id' => $data['category_id'] !== '' ? $data['category_id'] : null,
                    'base_unit_id' => $data['base_unit_id'],
                    'sku' => $data['sku'],
                    'name' => $data['name'],
                    'minimum_stock' => $data['minimum_stock'],
                    'purchase_price' => $data['purchase_price'],
                    'sale_price' => $data['sale_price'],
                ]);

                if (($data['pack_unit_id'] ?? '') !== '') {
                    $this->products->addUnit(
                        $actor,
                        $product,
                        $data['pack_unit_id'],
                        $data['conversion_factor'],
                        [
                            'purchase_price' => $data['purchase_price'],
                            'sale_price' => $data['sale_price'],
                        ],
                    );
                }
            }
        }
    }

    /**
     * Menandai batch gagal. Sengaja memakai koneksi yang sama di luar
     * transaksi yang sudah di-rollback: setelah rollback, transaksi kembali
     * bersih sehingga update ini aman.
     */
    private function markFailed(ProductImportBatch $batch, string $reason): void
    {
        ProductImportBatch::query()
            ->whereKey($batch->id)
            ->whereIn('status', [ProductImportBatch::STATUS_POSTING, ProductImportBatch::STATUS_VALIDATED])
            ->update([
                'status' => ProductImportBatch::STATUS_FAILED,
                'failure_reason' => mb_substr($reason, 0, 500),
                'updated_at' => now(),
            ]);

        $batch->refresh();
    }

    /**
     * @return array{ok: bool, delimiter: ?string, header: array<int, string>, rows: array<int, array{line: int, values: array<string, string>}>, errors: array<int, array{line: int, column: ?string, value: ?string, code: string, message: string}>}
     */
    private function parseStored(ProductImportBatch $batch): array
    {
        $disk = Storage::disk($batch->disk);

        if (! $disk->exists($batch->path)) {
            return [
                'ok' => false,
                'delimiter' => null,
                'header' => [],
                'rows' => [],
                'errors' => [[
                    'line' => 1,
                    'column' => null,
                    'value' => null,
                    'code' => 'FILE_MISSING',
                    'message' => 'File impor tidak ditemukan. Unggah ulang.',
                ]],
            ];
        }

        return $this->parser->parse($disk->path($batch->path));
    }

    /**
     * Membersihkan nama file asli untuk ditampilkan. Nama asli tidak pernah
     * dipakai sebagai nama simpanan.
     */
    private function cleanName(string $name): string
    {
        $base = basename($name);
        $clean = preg_replace('/[^\p{L}\p{N}._\- ]+/u', '_', $base) ?? 'import.csv';

        return mb_substr($clean, 0, 200);
    }
}
