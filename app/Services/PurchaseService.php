<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\PurchaseItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\Concerns\RetriesDeadlocks;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use Brick\Math\BigDecimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pembelian satu langkah (FT-05).
 *
 * Handbook v2.0 §5: satu simpan menghasilkan dokumen pembelian, barang masuk,
 * HPP baru, dan kas keluar — semuanya di dalam **satu** transaksi database.
 * Tidak ada PO, penerimaan terpisah, invoice pemasok, utang, approval, retur,
 * maupun reversal; semuanya dihapus dari scope.
 *
 * Invarian:
 *
 * - **Atomicity.** Seluruh efek berada dalam satu `DB::transaction`. Kegagalan
 *   di tahap mana pun membatalkan dokumen, item, stok, HPP, dan kas sekaligus.
 * - **Idempotency.** Kunci request unik per business; pengiriman ulang
 *   mengembalikan dokumen sebelumnya tanpa menambah stok atau mengurangi kas.
 * - **Ongkir.** Dialokasikan proporsional terhadap nilai beli baris dengan
 *   HALF_UP; baris terakhir menyerap sisa pembulatan sehingga jumlah alokasi
 *   **tepat sama** dengan ongkir yang dibayar.
 * - **Nomor dokumen.** `PB-YYYYMMDD-NNNN`, urutan per business per tanggal
 *   transaksi, diambil dari counter terkunci — bukan `MAX()+1`.
 */
class PurchaseService
{
    use RetriesDeadlocks;

    public const DEADLOCK_ATTEMPTS = 3;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly CashService $cash,
    ) {}

    /**
     * Mencatat pembelian.
     *
     * @param  array<int, array{product_unit_id: string, quantity: string|int, unit_price: string|int}>  $lines
     */
    public function create(
        User $actor,
        Location $location,
        Supplier $supplier,
        Account $account,
        string $transactionDate,
        string $shippingCost,
        array $lines,
        ?string $notes,
        string $idempotencyKey,
    ): PurchaseDocument {
        $this->assertScope($actor, $location, $supplier, $account);

        if ($lines === []) {
            throw new DomainException(
                'Pembelian harus memiliki minimal satu baris barang.',
                'PURCHASE_LINES_EMPTY',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $prepared = $this->prepareLines($actor, $lines);
        $shipping = InventoryMath::value($shippingCost);

        if ($shipping->isLessThan(0)) {
            throw new DomainException(
                'Ongkos kirim tidak boleh negatif.',
                'PURCHASE_SHIPPING_INVALID',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $allocated = $this->allocateShipping($prepared, $shipping);
        $grossAmount = $this->sumValues(array_map(fn (array $l): BigDecimal => $l['line_value'], $prepared));
        $totalAmount = InventoryMath::value($grossAmount->plus($shipping));

        $payloadHash = $this->payloadHash($actor, $location, $supplier, $account, $transactionDate, $shipping, $prepared, $notes);

        // Fast-path optimasi untuk retry duplikat; unique constraint di dalam
        // transaksi tetap menjadi otoritas final.
        $existing = $this->existingByIdempotency($actor, $idempotencyKey, $payloadHash);

        if ($existing !== null) {
            return $existing;
        }

        return $this->withDeadlockRetry(function () use (
            $actor, $location, $supplier, $account, $transactionDate, $notes,
            $prepared, $allocated, $shipping, $grossAmount, $totalAmount, $idempotencyKey, $payloadHash
        ): PurchaseDocument {
            try {
                return DB::transaction(function () use (
                    $actor, $location, $supplier, $account, $transactionDate, $notes,
                    $prepared, $allocated, $shipping, $grossAmount, $totalAmount, $idempotencyKey, $payloadHash
                ): PurchaseDocument {
                    $document = $this->createDocument(
                        $actor, $location, $supplier, $account, $transactionDate,
                        $notes, $grossAmount, $shipping, $totalAmount, $idempotencyKey, $payloadHash,
                    );

                    $movements = $this->postStock($actor, $location, $document, $prepared, $allocated);
                    $this->createItems($document, $prepared, $allocated, $movements);
                    $this->recordCashOutflow($actor, $account, $document, $totalAmount, $transactionDate);

                    return $document->load('items');
                });
            } catch (UniqueConstraintViolationException $e) {
                if (! $this->isIdempotencyConstraintViolation($e, 'purchase_documents_idempotency_unique')) {
                    throw $e;
                }

                // Kunci idempotency yang sama sudah dipakai request lain.
                $existing = $this->existingByIdempotency($actor, $idempotencyKey, $payloadHash);

                if ($existing === null) {
                    throw new DomainException(
                        'Pembelian dengan kunci ini sedang diproses. Ulangi permintaan.',
                        'PURCHASE_IN_PROGRESS',
                        Response::HTTP_CONFLICT,
                    );
                }

                return $existing;
            }
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Dokumen pembelian sebelumnya untuk kunci idempotency yang sama.
     */
    public function existingByIdempotency(User $actor, string $idempotencyKey, ?string $payloadHash = null): ?PurchaseDocument
    {
        $document = PurchaseDocument::query()
            ->where('business_id', $actor->business_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($document === null) {
            return null;
        }

        if ($payloadHash !== null && $document->payload_hash !== $payloadHash) {
            throw new DomainException(
                'Kunci idempotency sudah dipakai untuk payload yang berbeda.',
                'PURCHASE_IDEMPOTENCY_MISMATCH',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return $document->load('items');
    }

    /**
     * Menyiapkan baris: validasi, konversi ke satuan dasar, nilai beli.
     *
     * @param  array<int, array{product_unit_id: string, quantity: string|int, unit_price: string|int}>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function prepareLines(User $actor, array $lines): array
    {
        $unitIds = array_column($lines, 'product_unit_id');

        $productUnits = ProductUnit::query()
            ->whereIn('id', $unitIds)
            ->whereHas('product', fn ($q) => $q->where('business_id', $actor->business_id))
            ->get()
            ->keyBy('id');

        // Produk dan satuan dimuat terpisah agar tipenya tetap jelas bagi
        // analisis statis: `with('product:...')` mengembalikan Model generik,
        // sehingga akses properti tidak dapat diverifikasi.
        $productIds = $productUnits->pluck('product_id')->unique()->all();

        $products = Product::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $productIds)
            ->get(['id', 'sku', 'name', 'is_active'])
            ->keyBy('id');

        $unitIdsUsed = $productUnits->pluck('unit_id')->unique()->all();

        $units = Unit::query()
            ->whereIn('id', $unitIdsUsed)
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $prepared = [];

        foreach ($lines as $line) {
            /** @var ProductUnit|null $productUnit */
            $productUnit = $productUnits->get($line['product_unit_id']);

            if ($productUnit === null) {
                throw DomainException::crossBusiness();
            }

            $product = $products->get($productUnit->product_id);

            if ($product === null || ! $product->is_active) {
                throw new DomainException(
                    'Produk tidak aktif dan tidak dapat dibeli.',
                    'PURCHASE_PRODUCT_INACTIVE',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $unit = $units->get($productUnit->unit_id);

            $quantity = InventoryMath::qty($line['quantity']);
            $unitPrice = InventoryMath::value($line['unit_price']);

            if ($quantity->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Kuantitas pembelian harus lebih besar dari nol.',
                    'PURCHASE_QUANTITY_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            if ($unitPrice->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Harga beli harus lebih besar dari nol.',
                    'PURCHASE_PRICE_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $factor = InventoryMath::qty($productUnit->conversion_factor);

            if ($factor->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Faktor konversi satuan tidak valid.',
                    'PURCHASE_CONVERSION_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $prepared[] = [
                'product_unit' => $productUnit,
                'product' => $product,
                'unit' => $unit,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'conversion_factor' => $factor,
                'base_quantity' => InventoryMath::qty($quantity->multipliedBy($factor)),
                'line_value' => InventoryMath::value($unitPrice->multipliedBy($quantity)),
            ];
        }

        return $prepared;
    }

    /**
     * Mengalokasikan ongkir proporsional terhadap nilai beli baris.
     *
     * Rumus per baris: ongkir x (nilai baris / total nilai). Hasil dibulatkan
     * HALF_UP ke skala 4. Baris terakhir menerima **selisih** antara total
     * ongkir dan jumlah alokasi sebelumnya, sehingga:
     *
     * - jumlah seluruh alokasi tepat sama dengan ongkir yang dibayar;
     * - tidak ada rupiah yang hilang atau muncul akibat pembulatan.
     *
     * Jika total nilai baris nol (tidak mungkin karena harga wajib > 0), seluruh
     * ongkir dibebankan ke baris pertama agar tidak ada nilai yang menguap.
     *
     * @param  array<int, array<string, mixed>>  $prepared
     * @return array<int, BigDecimal>
     */
    public function allocateShipping(array $prepared, BigDecimal $shipping): array
    {
        $count = count($prepared);

        if ($count === 0) {
            return [];
        }

        if ($shipping->isZero()) {
            return array_fill(0, $count, InventoryMath::value('0'));
        }

        $totalValue = $this->sumValues(array_map(fn (array $l): BigDecimal => $l['line_value'], $prepared));

        if ($totalValue->isZero()) {
            $allocated = array_fill(0, $count, InventoryMath::value('0'));
            $allocated[0] = $shipping;

            return $allocated;
        }

        $allocated = [];
        $running = InventoryMath::value('0');

        for ($i = 0; $i < $count - 1; $i++) {
            $share = InventoryMath::value(
                $shipping->multipliedBy($prepared[$i]['line_value'])
                    ->dividedBy($totalValue, InventoryMath::VALUE_SCALE, InventoryMath::MODE),
            );

            $allocated[$i] = $share;
            $running = InventoryMath::value($running->plus($share));
        }

        // Baris terakhir menyerap sisa, sehingga total tepat sama.
        $allocated[$count - 1] = InventoryMath::value($shipping->minus($running));

        return $allocated;
    }

    private function createDocument(
        User $actor,
        Location $location,
        Supplier $supplier,
        Account $account,
        string $transactionDate,
        ?string $notes,
        BigDecimal $grossAmount,
        BigDecimal $shipping,
        BigDecimal $totalAmount,
        string $idempotencyKey,
        string $payloadHash,
    ): PurchaseDocument {
        return PurchaseDocument::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $actor->business_id,
            'location_id' => $location->id,
            'supplier_id' => $supplier->id,
            'account_id' => $account->id,
            'document_number' => $this->nextDocumentNumber($actor, $transactionDate),
            'transaction_date' => $transactionDate,
            'gross_amount' => (string) $grossAmount,
            'shipping_cost' => (string) $shipping,
            'total_amount' => (string) $totalAmount,
            'notes' => $notes,
            'status' => PurchaseDocument::STATUS_POSTED,
            'idempotency_key' => $idempotencyKey,
            'payload_hash' => $payloadHash,
            'created_by' => $actor->id,
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $prepared
     * @param  array<int, BigDecimal>  $allocated
     * @param  array<int, StockMovement>  $movements
     */
    private function createItems(PurchaseDocument $document, array $prepared, array $allocated, array $movements): void
    {
        /** @var array<string, array<int, string>> $costQueues */
        $costQueues = [];

        foreach ($movements as $movement) {
            $productId = (string) $movement->getAttribute('product_id');
            $costQueues[$productId][] = (string) InventoryMath::unitCost($movement->average_cost_after);
        }

        foreach ($prepared as $index => $line) {
            /** @var ProductUnit $productUnit */
            $productUnit = $line['product_unit'];

            $acquisition = InventoryMath::value($line['line_value']->plus($allocated[$index]));
            $productId = (string) $productUnit->product_id;
            $averageCostAfter = array_shift($costQueues[$productId]) ?? (string) InventoryMath::unitCost('0');

            PurchaseItem::query()->create([
                'id' => (string) Str::orderedUuid(),
                'purchase_document_id' => $document->id,
                'product_id' => $productUnit->product_id,
                'product_unit_id' => $productUnit->id,
                'product_name_snapshot' => (string) $line['product']->name,
                'sku_snapshot' => (string) $line['product']->sku,
                'unit_name_snapshot' => (string) $line['unit']?->name,
                'quantity' => (string) $line['quantity'],
                'conversion_factor_snapshot' => (string) $line['conversion_factor'],
                'base_quantity' => (string) $line['base_quantity'],
                'unit_price' => (string) $line['unit_price'],
                'line_value' => (string) $line['line_value'],
                'allocated_shipping_cost' => (string) $allocated[$index],
                'acquisition_value' => (string) $acquisition,
                'average_cost_after' => $averageCostAfter,
            ]);
        }
    }

    /**
     * Memposting barang masuk lewat FT-07 dan FT-08.
     *
     * @param  array<int, array<string, mixed>>  $prepared
     * @param  array<int, BigDecimal>  $allocated
     * @return array<int, StockMovement>
     */
    private function postStock(
        User $actor,
        Location $location,
        PurchaseDocument $document,
        array $prepared,
        array $allocated,
    ): array {
        $lines = [];

        foreach ($prepared as $index => $line) {
            /** @var ProductUnit $productUnit */
            $productUnit = $line['product_unit'];

            $lines[] = [
                'product_id' => $productUnit->product_id,
                'quantity' => (string) $line['base_quantity'],
                // Nilai perolehan baris (harga beli + alokasi ongkir) menjadi
                // penambah nilai persediaan; HPP dihitung FT-08 dari sini.
                'inventory_value' => (string) InventoryMath::value($line['line_value']->plus($allocated[$index])),
                'physical_date' => (string) $document->getAttribute('transaction_date'),
            ];
        }

        return $this->inventory->postReceipt($actor, $location, $lines, $document->document_number);
    }

    private function recordCashOutflow(
        User $actor,
        Account $account,
        PurchaseDocument $document,
        BigDecimal $totalAmount,
        string $transactionDate,
    ): void {
        if ($totalAmount->isZero()) {
            return;
        }

        $this->cash->recordPurchaseOutflow(
            $actor,
            $account,
            $document->id,
            (string) $totalAmount,
            $transactionDate,
        );
    }

    /**
     * Nomor dokumen berikutnya: PB-YYYYMMDD-NNNN.
     *
     * Counter diambil dari `purchase_number_sequences` yang dikunci
     * `SELECT FOR UPDATE`. Pembuatan baris counter memakai savepoint karena
     * dua pembelian pertama pada tanggal yang sama bisa berebut baris tersebut;
     * tanpa savepoint, pelanggaran unique akan membatalkan seluruh transaksi
     * PostgreSQL (25P02) dan langkah berikutnya gagal.
     *
     * Nomor yang sudah terbit tidak pernah dipakai ulang: counter hanya naik.
     */
    public function nextDocumentNumber(User $actor, string $date): string
    {
        $sequence = $this->lockOrCreateSequence($actor, $date);
        $next = (int) $sequence->last_number + 1;

        DB::table('purchase_number_sequences')
            ->where('id', $sequence->id)
            ->update(['last_number' => $next, 'updated_at' => now()]);

        return sprintf('PB-%s-%04d', str_replace('-', '', $date), $next);
    }

    /**
     * @return object{id: string, last_number: int}
     */
    private function lockOrCreateSequence(User $actor, string $date): object
    {
        $identity = ['business_id' => $actor->business_id, 'sequence_date' => $date];

        $exists = DB::table('purchase_number_sequences')->where($identity)->exists();

        if (! $exists) {
            try {
                DB::transaction(function () use ($identity): void {
                    DB::table('purchase_number_sequences')->insert([
                        'id' => (string) Str::orderedUuid(),
                        ...$identity,
                        'last_number' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
            } catch (UniqueConstraintViolationException) {
                // Proses lain membuat counter yang sama; lanjut ke penguncian.
            }
        }

        /** @var object $row */
        $row = DB::table('purchase_number_sequences')->where($identity)->lockForUpdate()->first();

        return $row;
    }

    private function assertScope(User $actor, Location $location, Supplier $supplier, Account $account): void
    {
        if ($location->business_id !== $actor->business_id
            || $supplier->business_id !== $actor->business_id
            || $account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        if (! in_array($location->id, $actor->allowedLocationIds(), true)) {
            throw DomainException::locationScope();
        }
    }

    /**
     * @param  array<int, BigDecimal>  $values
     */
    private function sumValues(array $values): BigDecimal
    {
        $total = InventoryMath::value('0');

        foreach ($values as $value) {
            $total = InventoryMath::value($total->plus($value));
        }

        return $total;
    }

    /**
     * @param  array<int, array<string, mixed>>  $prepared
     */
    private function payloadHash(
        User $actor,
        Location $location,
        Supplier $supplier,
        Account $account,
        string $transactionDate,
        BigDecimal $shipping,
        array $prepared,
        ?string $notes,
    ): string {
        $lines = array_map(static fn (array $l): array => [
            'product_unit_id' => $l['product_unit']->id,
            'quantity' => (string) $l['quantity'],
            'unit_price' => (string) $l['unit_price'],
        ], $prepared);

        return hash('sha256', (string) json_encode([
            'business_id' => $actor->business_id,
            'location_id' => $location->id,
            'supplier_id' => $supplier->id,
            'account_id' => $account->id,
            'transaction_date' => $transactionDate,
            'shipping_cost' => (string) $shipping,
            'lines' => $lines,
            'notes' => $notes,
        ]));
    }
}
