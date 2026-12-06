<?php

namespace App\Services\Inventory;

use App\Exceptions\DomainException;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Domain persediaan FT-07: ledger mutasi stok dan saldo per lokasi.
 *
 * Invarian yang dijaga di sini:
 *
 * - **I3 Atomicity.** Ledger dan saldo ditulis dalam satu transaksi database;
 *   kegagalan di salah satu langkah membatalkan keduanya.
 * - **I6 Identitas saldo.** Saldo diidentifikasi business + lokasi + produk,
 *   dijaga unique constraint.
 * - **I7 Locking.** Baris saldo dibuat dengan insert aman konflik lalu dikunci
 *   `SELECT ... FOR UPDATE`. Untuk beberapa produk, kunci diambil berurutan
 *   menurut `product_id`, bukan urutan masukan.
 * - **Stok tidak negatif.** Penolakan dilakukan setelah saldo terkunci,
 *   sehingga dua pengeluaran bersamaan tidak dapat sama-sama lolos.
 *
 * Batas scope (Handbook v2.0 FT-07): tidak ada karantina, reservasi, transfer,
 * opname, adjustment, reversal, maupun rekonsiliasi.
 *
 * Jalur pengguna saat ini hanya inisialisasi saldo awal (`opening`). Mutasi
 * `receipt`/`issue` disediakan untuk FT-05/FT-10 dan belum dibuka ke UI.
 */
class InventoryService
{
    public const SCOPE_OPENING = 'opening';

    /**
     * Batas percobaan ulang ketika terjadi deadlock antar transaksi.
     */
    private const DEADLOCK_ATTEMPTS = 3;

    /**
     * Inisialisasi saldo awal untuk beberapa produk pada satu lokasi.
     *
     * Idempotent terhadap `$idempotencyKey`: pemanggilan ulang dengan kunci
     * yang sama mengembalikan mutasi yang sudah dibuat tanpa menulis baris
     * baru. Kunci yang sama dengan payload berbeda ditolak.
     *
     * @param  array<int, array{product_id: string, quantity: string|int|float, inventory_value: string|int|float, physical_date: string}>  $lines
     * @return array<int, StockMovement>
     */
    public function initializeOpeningStock(
        User $actor,
        Location $location,
        array $lines,
        string $idempotencyKey,
    ): array {
        $this->assertLocationInScope($actor, $location);

        if ($lines === []) {
            throw new DomainException(
                'Inisialisasi saldo awal memerlukan minimal satu baris.',
                'INVENTORY_OPENING_EMPTY',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $payloadHash = $this->payloadHash($lines);

        $existing = $this->existingIdempotentResult($actor, $idempotencyKey, $payloadHash);

        if ($existing !== null) {
            return $existing;
        }

        return $this->withDeadlockRetry(function () use ($actor, $location, $lines, $idempotencyKey, $payloadHash): array {
            try {
                return DB::transaction(function () use ($actor, $location, $lines, $idempotencyKey, $payloadHash): array {
                    $reservedId = (string) Str::orderedUuid();

                    // Klaim kunci lebih dulu: mencegah dua request paralel
                    // sama-sama memposting sebelum salah satu commit.
                    DB::table('inventory_idempotency_keys')->insert([
                        'id' => $reservedId,
                        'business_id' => $actor->business_id,
                        'scope' => self::SCOPE_OPENING,
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'result_movement_ids' => json_encode([]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $movements = $this->postLines($actor, $location, $lines, StockMovement::TYPE_OPENING);

                    DB::table('inventory_idempotency_keys')
                        ->where('id', $reservedId)
                        ->update([
                            'result_movement_ids' => json_encode(array_map(
                                static fn (StockMovement $m): string => $m->id,
                                $movements,
                            )),
                            'updated_at' => now(),
                        ]);

                    return $movements;
                });
            } catch (UniqueConstraintViolationException) {
                // Request paralel memenangkan klaim kunci. Kembalikan hasilnya.
                $existing = $this->existingIdempotentResult($actor, $idempotencyKey, $payloadHash);

                if ($existing === null) {
                    throw new DomainException(
                        'Inisialisasi saldo awal sedang diproses. Ulangi permintaan.',
                        'INVENTORY_OPENING_IN_PROGRESS',
                        Response::HTTP_CONFLICT,
                    );
                }

                return $existing;
            }
        });
    }

    /**
     * Memposting baris mutasi dan memperbarui saldo secara atomik.
     *
     * Baris diurutkan menurut `product_id` sebelum dikunci agar transaksi
     * multi-produk tidak saling menunggu dalam urutan berlawanan.
     *
     * Dua arah mutasi ditangani di sini:
     *
     * - **Masuk** (`opening`, `receipt`): nilai persediaan bertambah sebesar
     *   `inventory_value` yang dikirim, lalu HPP berjalan dihitung ulang dari
     *   nilai dan kuantitas baru (moving weighted average).
     * - **Keluar** (`issue`): nilai keluar dihitung dari HPP berjalan pada
     *   saat itu, bukan dari nilai kiriman. Saat pengeluaran menghabiskan
     *   seluruh kuantitas, sisa nilai diserap agar saldo tepat nol.
     *
     * Setiap mutasi menghasilkan tepat satu `cost_events` yang menyimpan
     * kondisi sebelum dan sesudah, sehingga snapshot HPP transaksi lama tidak
     * pernah dihitung ulang.
     *
     * @param  array<int, array{product_id: string, quantity: string|int|float, inventory_value?: string|int|float, physical_date: string}>  $lines
     * @return array<int, StockMovement>
     */
    private function postLines(
        User $actor,
        Location $location,
        array $lines,
        string $movementType,
        ?string $sourceReference = null,
    ): array {
        usort($lines, static fn (array $a, array $b): int => $a['product_id'] <=> $b['product_id']);

        $isOutgoing = $movementType === StockMovement::TYPE_ISSUE;

        $products = Product::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', array_column($lines, 'product_id'))
            ->get(['id', 'sku'])
            ->keyBy('id');

        $movements = [];
        $now = now();

        foreach ($lines as $line) {
            $productId = $line['product_id'];
            $product = $products->get($productId);

            if ($product === null) {
                throw DomainException::crossBusiness();
            }

            $quantity = InventoryMath::qty($line['quantity']);

            if ($quantity->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Kuantitas mutasi harus lebih besar dari nol.',
                    'INVENTORY_QUANTITY_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $balance = $this->lockOrCreateBalance($actor, $location, $productId);

            // Cast `decimal` pada model mengembalikan string, bukan angka.
            // Seluruh perbandingan dan aritmetika melewati BigDecimal agar
            // tidak ada nilai uang yang menyentuh float.
            $currentQty = InventoryMath::qty($balance->quantity);
            $currentValue = InventoryMath::value($balance->inventory_value);
            $currentCost = InventoryMath::averageCost($currentValue, $currentQty);

            if ($isOutgoing) {
                if ($quantity->isGreaterThan($currentQty)) {
                    throw new DomainException(
                        'Stok tidak mencukupi untuk pengeluaran ini.',
                        'INVENTORY_INSUFFICIENT_STOCK',
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                    );
                }

                // Nilai keluar memakai HPP berjalan saat ini; pengeluaran
                // terakhir menyerap seluruh sisa nilai agar saldo tepat nol.
                $value = InventoryMath::outgoingValue($quantity, $currentQty, $currentValue, $currentCost);
                $quantityDelta = $quantity->negated();
                $valueDelta = $value->negated();
                $newQty = InventoryMath::qty($currentQty->minus($quantity));
                $newValue = InventoryMath::value($currentValue->minus($value));
            } else {
                $value = InventoryMath::value($line['inventory_value'] ?? '0');

                if ($value->isLessThan(0)) {
                    throw new DomainException(
                        'Nilai persediaan tidak boleh negatif.',
                        'INVENTORY_VALUE_INVALID',
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                    );
                }

                if ($movementType === StockMovement::TYPE_OPENING
                    && ($currentQty->isGreaterThan(0) || $currentValue->isGreaterThan(0))) {
                    throw new DomainException(
                        'Saldo awal hanya boleh diinisialisasi sekali per produk dan lokasi.',
                        'INVENTORY_OPENING_ALREADY_SET',
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                    );
                }

                $quantityDelta = $quantity;
                $valueDelta = $value;
                $newQty = InventoryMath::qty($currentQty->plus($quantity));
                $newValue = InventoryMath::value($currentValue->plus($value));
            }

            // HPP berjalan selalu diturunkan dari nilai persediaan otoritatif,
            // tidak pernah dihitung ulang dari HPP sebelumnya yang sudah dibulatkan.
            $newCost = InventoryMath::averageCost($newValue, $newQty);
            // I8: mutasi wajib menunjuk dokumen sumber. Pembelian mengirimkan
            // nomor dokumennya; tanpa dokumen (opening/issue) dipakai label
            // internal yang eksplisit, bukan penyamar dokumen transaksi.
            $sourceReference = $sourceReference !== null
                ? $sourceReference.':'.$product->sku
                : $this->sourceReference($movementType, $actor, $location, $product->sku);

            $movement = StockMovement::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $actor->business_id,
                'location_id' => $location->id,
                'product_id' => $productId,
                'movement_type' => $movementType,
                'quantity_delta' => (string) $quantityDelta,
                'value_delta' => (string) $valueDelta,
                'quantity_after' => (string) $newQty,
                'inventory_value_after' => (string) $newValue,
                'average_cost_after' => (string) $newCost,
                'source_reference' => $sourceReference,
                'physical_date' => $line['physical_date'],
                'posted_at' => $now,
                'created_by' => $actor->id,
            ]);

            // FT-08: satu cost event per mutasi, menyimpan kondisi sebelum dan
            // sesudah sehingga histori HPP dapat ditelusuri tanpa hitung ulang.
            CostEvent::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $actor->business_id,
                'location_id' => $location->id,
                'product_id' => $productId,
                'stock_movement_id' => $movement->id,
                'event_type' => $movementType,
                'source_reference' => $sourceReference,
                'quantity_before' => (string) $currentQty,
                'inventory_value_before' => (string) $currentValue,
                'average_cost_before' => (string) $currentCost,
                'quantity_delta' => (string) $quantityDelta,
                'value_delta' => (string) $valueDelta,
                'quantity_after' => (string) $newQty,
                'inventory_value_after' => (string) $newValue,
                'unit_cost_snapshot' => (string) $newCost,
                'physical_date' => $line['physical_date'],
                'posted_at' => $now,
                'created_by' => $actor->id,
            ]);

            $balance->setAttribute('quantity', (string) $newQty);
            $balance->setAttribute('inventory_value', (string) $newValue);
            $balance->setAttribute('average_unit_cost', (string) $newCost);
            $balance->save();

            $movements[] = $movement;
        }

        return $movements;
    }

    /**
     * Membuat baris saldo bila belum ada, lalu menguncinya.
     *
     * `SELECT ... FOR UPDATE` tidak mengunci baris yang belum ada, sehingga
     * pembuatan baris memakai INSERT yang tahan konflik lebih dulu.
     *
     * INSERT yang kalah balapan memunculkan `UniqueConstraintViolationException`.
     * Pada PostgreSQL pelanggaran constraint **membatalkan seluruh transaksi**,
     * dan perintah berikutnya gagal dengan `25P02: current transaction is
     * aborted`. Karena itu INSERT dibungkus savepoint: rollback ke savepoint
     * membersihkan status gagal tanpa membuang pekerjaan sebelumnya.
     */
    private function lockOrCreateBalance(User $actor, Location $location, string $productId): InventoryBalance
    {
        $identity = [
            'business_id' => $actor->business_id,
            'location_id' => $location->id,
            'product_id' => $productId,
        ];

        if (! InventoryBalance::query()->where($identity)->exists()) {
            try {
                DB::transaction(function () use ($identity): void {
                    InventoryBalance::query()->create([...$identity, 'id' => (string) Str::orderedUuid()]);
                });
            } catch (UniqueConstraintViolationException) {
                // Proses paralel membuat baris yang sama lebih dulu. Savepoint
                // milik `DB::transaction` sudah di-rollback, sehingga transaksi
                // pemanggil tetap dapat melanjutkan ke penguncian di bawah.
            }
        }

        /** @var InventoryBalance $locked */
        $locked = InventoryBalance::query()
            ->where($identity)
            ->lockForUpdate()
            ->firstOrFail();

        return $locked;
    }

    /**
     * Mengambil hasil sebelumnya untuk kunci idempotency yang sama.
     *
     * @return array<int, StockMovement>|null
     */
    private function existingIdempotentResult(User $actor, string $idempotencyKey, string $payloadHash): ?array
    {
        $row = DB::table('inventory_idempotency_keys')
            ->where('business_id', $actor->business_id)
            ->where('scope', self::SCOPE_OPENING)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($row === null) {
            return null;
        }

        if ($row->payload_hash !== $payloadHash) {
            throw new DomainException(
                'Kunci idempotency sudah dipakai untuk payload yang berbeda.',
                'INVENTORY_IDEMPOTENCY_MISMATCH',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        /** @var array<int, string> $ids */
        $ids = json_decode((string) $row->result_movement_ids, true) ?: [];

        if ($ids === []) {
            // Kunci sudah diklaim tetapi transaksi belum commit.
            throw new DomainException(
                'Inisialisasi saldo awal sedang diproses. Ulangi permintaan.',
                'INVENTORY_OPENING_IN_PROGRESS',
                Response::HTTP_CONFLICT,
            );
        }

        return StockMovement::query()
            ->whereIn('id', $ids)
            ->orderBy('product_id')
            ->get()
            ->all();
    }

    /**
     * Hash isi payload yang menentukan hasil mutasi.
     *
     * Baris diurutkan lebih dulu agar urutan masukan tidak mengubah hash.
     *
     * @param  array<int, array{product_id: string, quantity: mixed, inventory_value: mixed, physical_date: string}>  $lines
     */
    private function payloadHash(array $lines): string
    {
        $normalized = array_map(static fn (array $line): array => [
            'product_id' => $line['product_id'],
            'quantity' => (string) InventoryMath::qty($line['quantity']),
            'inventory_value' => (string) InventoryMath::value($line['inventory_value']),
            'physical_date' => $line['physical_date'],
        ], $lines);

        usort($normalized, static fn (array $a, array $b): int => $a['product_id'] <=> $b['product_id']);

        return hash('sha256', (string) json_encode($normalized));
    }

    /**
     * Referensi dokumen sumber yang dapat ditelusuri (I8).
     *
     * Tanpa modul transaksi, satu-satunya sumber sah adalah inisialisasi
     * saldo awal; labelnya dibuat eksplisit dan tidak menyamar sebagai
     * dokumen pembelian.
     */
    private function sourceReference(string $movementType, User $actor, Location $location, string $sku): string
    {
        return sprintf('%s:%s:%s:%s', $movementType, $location->code, $sku, Str::upper(Str::random(6)));
    }

    /**
     * Memastikan lokasi milik business aktor dan termasuk akses lokasinya.
     */
    private function assertLocationInScope(User $actor, Location $location): void
    {
        if ($location->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        if (! in_array($location->id, $actor->allowedLocationIds(), true)) {
            throw DomainException::locationScope();
        }
    }

    /**
     * Mengulang transaksi terbatas ketika PostgreSQL melaporkan deadlock.
     *
     * Pengurutan kunci sudah mencegah sebagian besar deadlock; retry di sini
     * menangani kasus yang tidak dapat dihindari (mis. dua transaksi membuat
     * baris saldo yang sama). Batasnya tetap, bukan percobaan tanpa akhir.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withDeadlockRetry(callable $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $e) {
                if (! $this->isDeadlock($e) || $attempt >= self::DEADLOCK_ATTEMPTS) {
                    throw $e;
                }

                usleep(20_000 * $attempt);
            }
        }
    }

    private function isDeadlock(QueryException $e): bool
    {
        $message = $e->getMessage();

        return str_contains($message, 'deadlock detected')
            || str_contains($message, 'could not serialize access');
    }

    /**
     * Memposting barang masuk dari dokumen sumber (kontrak FT-05/FT-10).
     *
     * Belum ada jalur pengguna yang memanggil ini: modul pembelian belum
     * tersedia. Method ini disediakan sebagai kontrak service dan diuji lewat
     * test adapter, bukan sebagai endpoint.
     *
     * @param  array<int, array{product_id: string, quantity: string|int|float, inventory_value: string|int|float, physical_date: string}>  $lines
     * @return array<int, StockMovement>
     */
    public function postReceipt(User $actor, Location $location, array $lines, ?string $sourceReference = null): array
    {
        $this->assertLocationInScope($actor, $location);

        return $this->withDeadlockRetry(fn (): array => DB::transaction(
            fn (): array => $this->postLines($actor, $location, $lines, StockMovement::TYPE_RECEIPT, $sourceReference),
        ));
    }

    /**
     * Memposting barang keluar (kontrak FT-10).
     *
     * Nilai keluar dihitung dari HPP berjalan, bukan dari nilai kiriman.
     * Sebelum FT-10 tersedia, method ini hanya dipakai test adapter.
     *
     * @param  array<int, array{product_id: string, quantity: string|int|float, physical_date: string}>  $lines
     * @return array<int, StockMovement>
     */
    public function postIssue(User $actor, Location $location, array $lines, ?string $sourceReference = null): array
    {
        $this->assertLocationInScope($actor, $location);

        return $this->withDeadlockRetry(fn (): array => DB::transaction(
            fn (): array => $this->postLines($actor, $location, $lines, StockMovement::TYPE_ISSUE, $sourceReference),
        ));
    }

    /**
     * Saldo satu produk pada satu lokasi, atau null bila belum ada.
     */
    public function balanceFor(User $actor, Location $location, string $productId): ?InventoryBalance
    {
        $this->assertLocationInScope($actor, $location);

        return InventoryBalance::query()
            ->where('business_id', $actor->business_id)
            ->where('location_id', $location->id)
            ->where('product_id', $productId)
            ->first();
    }

    /**
     * HPP berjalan untuk satu produk pada satu lokasi.
     *
     * Dibaca dari saldo, bukan dihitung ulang dari ledger: nilai persediaan
     * adalah sumber kebenaran, dan pembulatan tidak boleh menumpuk.
     */
    public function averageCostFor(User $actor, Location $location, string $productId): BigDecimal
    {
        $balance = $this->balanceFor($actor, $location, $productId);

        if ($balance === null) {
            return BigDecimal::zero()->toScale(InventoryMath::UNIT_COST_SCALE);
        }

        return InventoryMath::unitCost($balance->average_unit_cost);
    }
}
