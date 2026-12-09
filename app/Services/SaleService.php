<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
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
 * Penjualan langsung POS (FT-10).
 *
 * Handbook v2.0 §7: tanpa shift, tanpa pelanggan, lunas saat checkout, tanpa
 * diskon. Pembayaran campuran tunai/nontunai dicatat langsung.
 *
 * Invarian:
 *
 * - **Harga dari server.** Harga jual dibaca dari `product_units`, bukan dari
 *   browser. Jika harga berubah sejak keranjang dibuat, checkout ditolak
 *   (`SALE_PRICE_CHANGED`) dan pengguna harus konfirmasi ulang — tidak pernah
 *   diam-diam memakai harga baru.
 * - **Total alokasi tepat.** Jumlah seluruh alokasi pembayaran harus sama
 *   persis dengan total penjualan; kurang atau lebih satu unit ditolak.
 * - **Kas bersih.** Yang dicatat ke ledger adalah alokasi per metode, bukan
 *   uang diterima. Kembalian bukan penerimaan.
 * - **Stok tidak negatif.** Kebutuhan per produk dijumlahkan dulu dalam
 *   satuan dasar, lalu dikurangi lewat InventoryService yang mengunci saldo.
 * - **Snapshot HPP.** HPP diambil dari saldo berjalan pada saat posting dan
 *   disimpan, sehingga pembelian berikutnya tidak mengubahnya.
 */
class SaleService
{
    use RetriesDeadlocks;

    public const DEADLOCK_ATTEMPTS = 3;

    public function __construct(
        private readonly InventoryService $inventory,
        private readonly CashService $cash,
    ) {}

    /**
     * Mencatat penjualan.
     *
     * @param  array<int, array{product_unit_id: string, quantity: string|int, unit_price: string|int}>  $lines
     * @param  array<int, array{payment_method_id: string, account_id: string, amount: string|int, cash_received?: string|int}>  $payments
     */
    public function create(
        User $actor,
        Location $location,
        string $transactionDate,
        array $lines,
        array $payments,
        string $idempotencyKey,
    ): Sale {
        if ($location->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        if (! in_array($location->id, $actor->allowedLocationIds(), true)) {
            throw DomainException::locationScope();
        }

        if ($lines === []) {
            throw new DomainException(
                'Keranjang tidak boleh kosong.',
                'SALE_CART_EMPTY',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if ($payments === []) {
            throw new DomainException(
                'Penjualan harus memiliki minimal satu pembayaran.',
                'SALE_PAYMENT_EMPTY',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $prepared = $this->prepareLines($actor, $lines);
        $total = $this->sumValues(array_map(fn (array $l): BigDecimal => $l['line_total'], $prepared));
        $settlement = $this->preparePayments($actor, $payments, $total);

        $payloadHash = $this->payloadHash($actor, $location, $transactionDate, $prepared, $settlement);

        // Fast-path optimasi untuk retry duplikat agar tidak mengunci baris
        // sequence harian; unique constraint di dalam transaksi tetap otoritas.
        $existing = $this->existingByIdempotency($actor, $idempotencyKey, $payloadHash);

        if ($existing !== null) {
            return $existing;
        }

        return $this->withDeadlockRetry(function () use (
            $actor, $location, $transactionDate, $prepared, $settlement,
            $total, $idempotencyKey, $payloadHash
        ): Sale {
            try {
                return DB::transaction(function () use (
                    $actor, $location, $transactionDate, $prepared, $settlement,
                    $total, $idempotencyKey, $payloadHash
                ): Sale {
                    $sale = Sale::query()->create([
                        'id' => (string) Str::orderedUuid(),
                        'business_id' => $actor->business_id,
                        'location_id' => $location->id,
                        'document_number' => $this->nextDocumentNumber($actor, $transactionDate),
                        'transaction_date' => $transactionDate,
                        'gross_amount' => (string) $total,
                        'total_amount' => (string) $total,
                        'paid_amount' => (string) $settlement['paid'],
                        'change_amount' => (string) $settlement['change'],
                        'status' => Sale::STATUS_POSTED,
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'created_by' => $actor->id,
                    ]);

                    $this->createItems($sale, $prepared, $actor, $location, $transactionDate);
                    $this->createPayments($sale, $settlement['rows']);
                    $this->recordCash($actor, $sale, $settlement['rows'], $transactionDate);

                    return $sale->load(['items', 'payments']);
                });
            } catch (UniqueConstraintViolationException $e) {
                if (! $this->isIdempotencyConstraintViolation($e, 'sales_idempotency_unique')) {
                    throw $e;
                }

                $existing = $this->existingByIdempotency($actor, $idempotencyKey, $payloadHash);

                if ($existing === null) {
                    throw new DomainException(
                        'Penjualan dengan kunci ini sedang diproses. Ulangi permintaan.',
                        'SALE_IN_PROGRESS',
                        Response::HTTP_CONFLICT,
                    );
                }

                return $existing;
            }
        }, self::DEADLOCK_ATTEMPTS);
    }

    /**
     * Penjualan sebelumnya untuk kunci idempotency yang sama.
     */
    public function existingByIdempotency(User $actor, string $idempotencyKey, ?string $payloadHash = null): ?Sale
    {
        $sale = Sale::query()
            ->where('business_id', $actor->business_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($sale === null) {
            return null;
        }

        if ($payloadHash !== null && $sale->payload_hash !== $payloadHash) {
            throw new DomainException(
                'Kunci idempotency sudah dipakai untuk payload yang berbeda.',
                'SALE_IDEMPOTENCY_MISMATCH',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return $sale->load(['items', 'payments']);
    }

    /**
     * Menyiapkan baris keranjang: validasi, konversi, harga dari server.
     *
     * @param  array<int, array{product_unit_id: string, quantity: string|int, unit_price: string|int}>  $lines
     * @return array<int, array<string, mixed>>
     */
    private function prepareLines(User $actor, array $lines): array
    {
        $unitIds = array_column($lines, 'product_unit_id');

        $productUnits = ProductUnit::query()
            ->whereIn('id', $unitIds)
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $productIds = $productUnits->pluck('product_id')->unique()->all();

        $products = Product::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', $productIds)
            ->get(['id', 'sku', 'name', 'is_active'])
            ->keyBy('id');

        $unitLookup = Unit::query()
            ->whereIn('id', $productUnits->pluck('unit_id')->unique()->all())
            ->get(['id', 'code', 'name'])
            ->keyBy('id');

        $prepared = [];

        foreach ($lines as $line) {
            /** @var ProductUnit|null $productUnit */
            $productUnit = $productUnits->get($line['product_unit_id']);

            if ($productUnit === null) {
                throw new DomainException(
                    'Satuan produk tidak aktif atau tidak ditemukan.',
                    'SALE_UNIT_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $product = $products->get($productUnit->product_id);

            if ($product === null) {
                throw DomainException::crossBusiness();
            }

            if (! $product->is_active) {
                throw new DomainException(
                    'Produk tidak aktif dan tidak dapat dijual.',
                    'SALE_PRODUCT_INACTIVE',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $quantity = InventoryMath::qty($line['quantity']);

            if ($quantity->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Kuantitas harus lebih besar dari nol.',
                    'SALE_QUANTITY_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            // Harga dari server, bukan dari browser.
            $serverPrice = InventoryMath::value($productUnit->sale_price);

            if ($serverPrice->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Harga jual belum tersedia untuk satuan ini.',
                    'SALE_PRICE_MISSING',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $clientPrice = InventoryMath::value($line['unit_price']);

            if (! $clientPrice->isEqualTo($serverPrice)) {
                throw new DomainException(
                    'Harga berubah menjadi '.$serverPrice.'. Konfirmasi ulang sebelum menyimpan.',
                    'SALE_PRICE_CHANGED',
                    Response::HTTP_CONFLICT,
                );
            }

            $factor = InventoryMath::qty($productUnit->conversion_factor);

            $prepared[] = [
                'product_unit' => $productUnit,
                'product' => $product,
                'unit' => $unitLookup->get($productUnit->unit_id),
                'quantity' => $quantity,
                'conversion_factor' => $factor,
                'base_quantity' => InventoryMath::qty($quantity->multipliedBy($factor)),
                'unit_price' => $serverPrice,
                'line_total' => InventoryMath::value($serverPrice->multipliedBy($quantity)),
            ];
        }

        return $prepared;
    }

    /**
     * Menyiapkan alokasi pembayaran dan memastikan totalnya tepat.
     *
     * @param  array<int, array{payment_method_id: string, account_id: string, amount: string|int, cash_received?: string|int}>  $payments
     * @return array{paid: BigDecimal, change: BigDecimal, rows: array<int, array<string, mixed>>}
     */
    private function preparePayments(User $actor, array $payments, BigDecimal $total): array
    {
        $methods = PaymentMethod::query()
            ->whereIn('id', array_column($payments, 'payment_method_id'))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $accounts = Account::query()
            ->where('business_id', $actor->business_id)
            ->whereIn('id', array_column($payments, 'account_id'))
            ->where('is_active', true)
            ->get()
            ->keyBy('id');

        $rows = [];
        $paid = InventoryMath::value('0');
        $change = InventoryMath::value('0');

        foreach ($payments as $payment) {
            /** @var PaymentMethod|null $method */
            $method = $methods->get($payment['payment_method_id']);

            if ($method === null) {
                throw new DomainException(
                    'Metode pembayaran tidak aktif atau tidak ditemukan.',
                    'SALE_PAYMENT_METHOD_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            /** @var Account|null $account */
            $account = $accounts->get($payment['account_id']);

            if ($account === null) {
                throw new DomainException(
                    'Akun pembayaran tidak aktif atau bukan milik business ini.',
                    'SALE_ACCOUNT_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $amount = InventoryMath::value($payment['amount']);

            if ($amount->isLessThanOrEqualTo(0)) {
                throw new DomainException(
                    'Nominal pembayaran harus lebih besar dari nol.',
                    'SALE_PAYMENT_AMOUNT_INVALID',
                    Response::HTTP_UNPROCESSABLE_ENTITY,
                );
            }

            $isCash = $method->method_type === PaymentMethod::TYPE_CASH;
            $cashReceived = null;
            $rowChange = InventoryMath::value('0');

            if ($isCash) {
                $cashReceived = InventoryMath::value($payment['cash_received'] ?? $payment['amount']);

                if ($cashReceived->isLessThan($amount)) {
                    throw new DomainException(
                        'Uang tunai diterima kurang dari alokasi tunai.',
                        'SALE_CASH_INSUFFICIENT',
                        Response::HTTP_UNPROCESSABLE_ENTITY,
                    );
                }

                $rowChange = InventoryMath::value($cashReceived->minus($amount));
                $change = InventoryMath::value($change->plus($rowChange));
            }

            $paid = InventoryMath::value($paid->plus($amount));

            $rows[] = [
                'method' => $method,
                'account' => $account,
                'amount' => $amount,
                'cash_received' => $cashReceived,
                'change' => $rowChange,
            ];
        }

        if (! $paid->isEqualTo($total)) {
            throw new DomainException(
                'Total pembayaran harus sama dengan total penjualan.',
                'SALE_PAYMENT_MISMATCH',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return ['paid' => $paid, 'change' => $change, 'rows' => $rows];
    }

    /**
     * Menyimpan item, menjalankan stok keluar, dan menuliskan snapshot HPP.
     *
     * @param  array<int, array<string, mixed>>  $prepared
     */
    private function createItems(Sale $sale, array $prepared, User $actor, Location $location, string $date): void
    {
        // Kebutuhan stok dijumlahkan per produk dalam satuan dasar lebih dulu:
        // satu produk dapat muncul beberapa kali dengan satuan berbeda.
        $needs = [];

        foreach ($prepared as $line) {
            $productId = $line['product']->getKey();
            $needs[$productId] = InventoryMath::qty(
                ($needs[$productId] ?? InventoryMath::qty('0'))->plus($line['base_quantity']),
            );
        }

        $movements = $this->inventory->postIssue(
            $actor,
            $location,
            array_map(static fn (string $productId, BigDecimal $qty): array => [
                'product_id' => $productId,
                'quantity' => (string) $qty,
                'physical_date' => $date,
            ], array_keys($needs), $needs),
            $sale->document_number,
        );

        $hppByProduct = [];

        foreach ($movements as $movement) {
            // HPP per unit keluar diturunkan dari nilai keluar dan kuantitas
            // keluar aktual, bukan `average_cost_after` (yang bernilai 0 ketika
            // penjualan menghabiskan stok terakhir).
            $outValue = InventoryMath::value((string) $movement->getAttribute('value_delta'))->abs();
            $outQty = InventoryMath::qty((string) $movement->getAttribute('quantity_delta'))->abs();
            $hppByProduct[(string) $movement->getAttribute('product_id')] = InventoryMath::averageCost($outValue, $outQty);
        }

        foreach ($prepared as $line) {
            $productId = (string) $line['product']->getKey();
            $unitCost = $hppByProduct[$productId] ?? InventoryMath::unitCost('0');

            SaleItem::query()->create([
                'id' => (string) Str::orderedUuid(),
                'sale_id' => $sale->id,
                'product_id' => $productId,
                'product_unit_id' => $line['product_unit']->getKey(),
                'product_name_snapshot' => (string) $line['product']->name,
                'sku_snapshot' => (string) $line['product']->sku,
                'unit_name_snapshot' => (string) ($line['unit']?->getAttribute('name') ?? ''),
                'quantity' => (string) $line['quantity'],
                'conversion_factor_snapshot' => (string) $line['conversion_factor'],
                'base_quantity' => (string) $line['base_quantity'],
                'unit_price_snapshot' => (string) $line['unit_price'],
                'line_total' => (string) $line['line_total'],
                'hpp_unit_cost_snapshot' => (string) $unitCost,
                'hpp_total_snapshot' => (string) InventoryMath::value($unitCost->multipliedBy($line['base_quantity'])),
            ]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function createPayments(Sale $sale, array $rows): void
    {
        foreach ($rows as $row) {
            SalePayment::query()->create([
                'id' => (string) Str::orderedUuid(),
                'sale_id' => $sale->id,
                'payment_method_id' => $row['method']->getKey(),
                'account_id' => $row['account']->getKey(),
                'amount' => (string) $row['amount'],
                'cash_received' => $row['cash_received'] === null ? null : (string) $row['cash_received'],
                'change_amount' => (string) $row['change'],
            ]);
        }
    }

    /**
     * Mencatat penerimaan kas per akun.
     *
     * Nilai yang dicatat adalah alokasi per metode (kas bersih), bukan uang
     * diterima. Kembalian tidak pernah menambah saldo.
     *
     * Alokasi ke akun yang sama digabung menjadi satu mutasi. Ledger memiliki
     * unique index `(business_id, account_id, source_type, source_id)` untuk
     * mencegah satu dokumen mencatat penerimaan dua kali; tanpa penggabungan,
     * penjualan campuran ke satu akun (mis. tunai + QRIS ke kas yang sama)
     * akan ditolak sebagai duplikat padahal sah. Jumlah yang dicatat tetap
     * sama: total alokasi ke akun tersebut.
     *
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function recordCash(User $actor, Sale $sale, array $rows, string $date): void
    {
        /** @var array<string, array{account: Account, amount: BigDecimal}> $byAccount */
        $byAccount = [];

        foreach ($rows as $row) {
            /** @var Account $account */
            $account = $row['account'];
            $key = (string) $account->getKey();

            $byAccount[$key] ??= ['account' => $account, 'amount' => InventoryMath::value('0')];
            $byAccount[$key]['amount'] = InventoryMath::value(
                $byAccount[$key]['amount']->plus($row['amount']),
            );
        }

        foreach ($byAccount as $entry) {
            $this->cash->recordSaleInflow(
                $actor,
                $entry['account'],
                (string) $sale->getKey(),
                (string) $entry['amount'],
                $date,
            );
        }
    }

    /**
     * Nomor berikutnya: SJ-YYYYMMDD-NNNN, urutan per business per tanggal.
     */
    public function nextDocumentNumber(User $actor, string $date): string
    {
        $identity = ['business_id' => $actor->business_id, 'sequence_date' => $date];

        if (! DB::table('sale_number_sequences')->where($identity)->exists()) {
            try {
                DB::transaction(function () use ($identity): void {
                    DB::table('sale_number_sequences')->insert([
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
        $row = DB::table('sale_number_sequences')->where($identity)->lockForUpdate()->first();

        $next = (int) $row->last_number + 1;

        DB::table('sale_number_sequences')
            ->where('id', $row->id)
            ->update(['last_number' => $next, 'updated_at' => now()]);

        return sprintf('SJ-%s-%04d', str_replace('-', '', $date), $next);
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
     * @param  array<string, mixed>  $settlement
     */
    private function payloadHash(User $actor, Location $location, string $date, array $prepared, array $settlement): string
    {
        $lines = array_map(static fn (array $l): array => [
            'product_unit_id' => (string) $l['product_unit']->getKey(),
            'quantity' => (string) $l['quantity'],
            'unit_price' => (string) $l['unit_price'],
        ], $prepared);

        $payments = array_map(static fn (array $p): array => [
            'payment_method_id' => (string) $p['method']->getKey(),
            'account_id' => (string) $p['account']->getKey(),
            'amount' => (string) $p['amount'],
        ], $settlement['rows']);

        return hash('sha256', (string) json_encode([
            'business_id' => $actor->business_id,
            'location_id' => $location->id,
            'transaction_date' => $date,
            'lines' => $lines,
            'payments' => $payments,
        ]));
    }
}
