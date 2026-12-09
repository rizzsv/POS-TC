<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\ExpenseCategory;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\PurchaseItem;
use App\Models\SaleItem;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\Concerns\RetriesDeadlocks;
use App\Services\DashboardService;
use App\Services\ExpenseService;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use App\Services\PurchaseService;
use App\Services\SaleService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDOException;
use RuntimeException;
use Tests\TestCase;

/**
 * Pengujian FT-20 Integrity Kernel pada PostgreSQL asli.
 *
 * Memverifikasi:
 * - Guard keselamatan database test.
 * - Keterlacakan `source_reference` multi-item tanpa overwrite.
 * - Snapshot HPP penjualan yang menghabiskan stok terakhir & rekonsiliasi laba kotor.
 * - Deadlock/serialization retry (SQLSTATE 40P01 & 40001), anti-nested-retry, dan non-retry error bisnis.
 * - Retry aman setelah rollback failure injection dengan idempotency key yang sama.
 * - Immutability snapshot historis setelah master diubah.
 * - Rekonsiliasi menyeluruh dokumen–ledger–saldo–HPP–kas.
 */
class IntegrityKernelTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * @return array<string, string>
     */
    protected function suiteEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'temancanggih_test',
            'DB_URL' => '',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    public function test_database_guard_rejects_non_test_databases_and_accepts_test_databases(): void
    {
        // Konfigurasi sah tidak melempar exception.
        $this->assertSafeTestDatabase('sqlite', ':memory:');
        $this->assertSafeTestDatabase('pgsql', 'temancanggih_test');

        $unsafeCases = [
            ['pgsql', 'temancanggih_dev'],
            ['pgsql', 'temancanggih_prod'],
            ['pgsql', ''],
            ['sqlite', '/tmp/dev.sqlite'],
            ['mysql', 'temancanggih_test'],
            ['', ''],
        ];

        foreach ($unsafeCases as [$driver, $database]) {
            try {
                $this->assertSafeTestDatabase($driver, $database);
                $this->fail("Guard seharusnya menolak driver={$driver} database={$database}");
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('TEST DATABASE GUARD', $e->getMessage());
            }
        }
    }

    public function test_multi_item_purchase_and_sale_preserve_clean_source_references(): void
    {
        $f = $this->fixture();

        $p2 = $this->makeProduct($f['business'], $f['unit'], 'SKU-MULTI-B', 'Barang B', '20000.0000');
        $p3 = $this->makeProduct($f['business'], $f['unit'], 'SKU-MULTI-C', 'Barang C', '30000.0000');

        $purchase = $this->app->make(PurchaseService::class)->create(
            $f['actor'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '3000.0000',
            [
                ['product_unit_id' => $f['productUnit']->id, 'quantity' => '10', 'unit_price' => '10000.0000'],
                ['product_unit_id' => $p2['productUnit']->id, 'quantity' => '10', 'unit_price' => '15000.0000'],
                ['product_unit_id' => $p3['productUnit']->id, 'quantity' => '10', 'unit_price' => '25000.0000'],
            ],
            null,
            'ft20-multi-pur',
        );

        $receiptRefs = StockMovement::query()
            ->where('business_id', $f['business']->id)
            ->where('movement_type', StockMovement::TYPE_RECEIPT)
            ->pluck('source_reference')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            $purchase->document_number.':SKU-FT20-A',
            $purchase->document_number.':SKU-MULTI-B',
            $purchase->document_number.':SKU-MULTI-C',
        ], $receiptRefs);

        // Pastikan average_cost_after terisi pada purchase_items baru dan cocok dengan ledger.
        foreach ($purchase->items as $item) {
            $movement = StockMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('product_id', $item->product_id)
                ->where('movement_type', StockMovement::TYPE_RECEIPT)
                ->firstOrFail();

            $this->assertSame((string) $movement->average_cost_after, (string) $item->average_cost_after);
            $this->assertTrue(InventoryMath::unitCost($item->average_cost_after)->isGreaterThan(0));
        }

        $sale = $this->app->make(SaleService::class)->create(
            $f['actor'],
            $f['location'],
            '2026-12-10',
            [
                ['product_unit_id' => $f['productUnit']->id, 'quantity' => '1', 'unit_price' => '15000.0000'],
                ['product_unit_id' => $p2['productUnit']->id, 'quantity' => '1', 'unit_price' => '20000.0000'],
                ['product_unit_id' => $p3['productUnit']->id, 'quantity' => '1', 'unit_price' => '30000.0000'],
            ],
            [
                ['payment_method_id' => $f['method']->id, 'account_id' => $f['account']->id, 'amount' => '65000.0000', 'cash_received' => '65000.0000'],
            ],
            'ft20-multi-sale',
        );

        $issueRefs = StockMovement::query()
            ->where('business_id', $f['business']->id)
            ->where('movement_type', StockMovement::TYPE_ISSUE)
            ->pluck('source_reference')
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            $sale->document_number.':SKU-FT20-A',
            $sale->document_number.':SKU-MULTI-B',
            $sale->document_number.':SKU-MULTI-C',
        ], $issueRefs);
    }

    public function test_sale_exhausting_last_stock_preserves_accurate_hpp_snapshot_and_reconciles_gross_profit(): void
    {
        $f = $this->fixture();

        // Beli 2 PCS @ 10.000 + ongkir 2.000 => nilai persediaan 22.000, HPP 11.000/PCS.
        $this->app->make(PurchaseService::class)->create(
            $f['actor'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '2000.0000',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '2', 'unit_price' => '10000.0000']],
            null,
            'ft20-exhaust-pur',
        );

        // Jual SELURUH 2 PCS @ 15.000 => total 30.000, stok akhir = 0, average_cost_after = 0.
        $sale = $this->app->make(SaleService::class)->create(
            $f['actor'],
            $f['location'],
            '2026-12-10',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '2', 'unit_price' => '15000.0000']],
            [['payment_method_id' => $f['method']->id, 'account_id' => $f['account']->id, 'amount' => '30000.0000', 'cash_received' => '30000.0000']],
            'ft20-exhaust-sale',
        );

        $balance = InventoryBalance::query()
            ->where('location_id', $f['location']->id)
            ->where('product_id', $f['product']->id)
            ->firstOrFail();

        $this->assertSame('0.000000', (string) $balance->quantity);
        $this->assertSame('0.0000', (string) $balance->inventory_value);
        $this->assertSame('0.00000000', (string) $balance->average_unit_cost);

        /** @var SaleItem $saleItem */
        $saleItem = $sale->items->firstOrFail();
        $issueMovement = StockMovement::query()
            ->where('business_id', $f['business']->id)
            ->where('movement_type', StockMovement::TYPE_ISSUE)
            ->firstOrFail();
        $costEvent = CostEvent::query()
            ->where('stock_movement_id', $issueMovement->id)
            ->firstOrFail();

        // Snapshot HPP harus berasal dari biaya keluar aktual (22.000 / 2 = 11.000), bukan 0.
        $this->assertSame('11000.00000000', (string) $saleItem->hpp_unit_cost_snapshot);
        $this->assertSame('22000.0000', (string) $saleItem->hpp_total_snapshot);
        $this->assertSame('11000.00000000', (string) $costEvent->average_cost_before);
        $this->assertSame((string) InventoryMath::value($issueMovement->value_delta)->abs(), (string) $saleItem->hpp_total_snapshot);
        $this->assertSame((string) InventoryMath::value($costEvent->value_delta)->abs(), (string) $saleItem->hpp_total_snapshot);

        // Rekonsiliasi laba kotor pada DashboardService: 30.000 - 22.000 = 8.000.
        $summary = $this->app->make(DashboardService::class)->summary(
            $f['actor'],
            '2026-12-10',
            '2026-12-11',
            $f['location']->id,
        );

        $this->assertSame('30000.0000', $summary['sales']['net']);
        $this->assertSame('22000.0000', $summary['sales_hpp']);
        $this->assertSame('8000.0000', $summary['gross_profit']);
    }

    public function test_deadlock_retry_retries_sqlstate_40p01_and_40001_from_scratch_and_never_retries_domain_or_nested(): void
    {
        $runner = new class
        {
            use RetriesDeadlocks;

            public function run(callable $callback, int $attempts = 3): mixed
            {
                return $this->withDeadlockRetry($callback, $attempts);
            }
        };

        // 1. SQLSTATE 40P01 (deadlock) diulang dari awal dan berhasil pada percobaan ke-2.
        $deadlockAttempts = 0;
        $result = $runner->run(function () use (&$deadlockAttempts): string {
            $deadlockAttempts++;

            if ($deadlockAttempts === 1) {
                throw $this->fakeQueryException('40P01', 'SQLSTATE[40P01]: simulated');
            }

            return 'ok-40p01';
        });

        $this->assertSame('ok-40p01', $result);
        $this->assertSame(2, $deadlockAttempts);

        // 2. SQLSTATE 40001 (serialization failure) diulang dan berhasil pada percobaan ke-2.
        $serialAttempts = 0;
        $result2 = $runner->run(function () use (&$serialAttempts): string {
            $serialAttempts++;

            if ($serialAttempts === 1) {
                throw $this->fakeQueryException('40001', 'SQLSTATE[40001]: simulated');
            }

            return 'ok-40001';
        });

        $this->assertSame('ok-40001', $result2);
        $this->assertSame(2, $serialAttempts);

        // 3. DomainException (error bisnis) TIDAK PERNAH diulang.
        $domainAttempts = 0;
        try {
            $runner->run(function () use (&$domainAttempts): never {
                $domainAttempts++;
                throw new DomainException('Error bisnis', 'TEST_DOMAIN', 422);
            });
            $this->fail('DomainException harus dilempar.');
        } catch (DomainException) {
            $this->assertSame(1, $domainAttempts);
        }

        // 4. QueryException non-deadlock (mis. 42P01) TIDAK PERNAH diulang.
        $otherSqlAttempts = 0;
        try {
            $runner->run(function () use (&$otherSqlAttempts): never {
                $otherSqlAttempts++;
                throw $this->fakeQueryException('42P01', 'undefined table');
            });
            $this->fail('QueryException non-deadlock harus dilempar.');
        } catch (QueryException) {
            $this->assertSame(1, $otherSqlAttempts);
        }

        // 5. Nested retry DILARANG ketika DB::transactionLevel() > 0.
        $nestedAttempts = 0;
        try {
            DB::transaction(function () use ($runner, &$nestedAttempts): void {
                $runner->run(function () use (&$nestedAttempts): never {
                    $nestedAttempts++;
                    throw $this->fakeQueryException('40P01', 'nested deadlock');
                });
            });
            $this->fail('Deadlock dalam transaksi harus naik tanpa nested retry.');
        } catch (QueryException) {
            $this->assertSame(1, $nestedAttempts);
        }
    }

    public function test_retry_after_rollback_with_same_idempotency_key_succeeds_cleanly(): void
    {
        $f = $this->fixture();

        $failingCash = new class extends CashService
        {
            public function recordPurchaseOutflow(User $actor, Account $account, string $purchaseDocumentId, string $amount, string $occurredAt): CashMovement
            {
                throw new RuntimeException('Simulated mid-transaction cash failure');
            }
        };

        $failingPurchase = new PurchaseService($this->app->make(InventoryService::class), $failingCash);

        try {
            $failingPurchase->create(
                $f['actor'],
                $f['location'],
                $f['supplier'],
                $f['account'],
                '2026-12-10',
                '0',
                [['product_unit_id' => $f['productUnit']->id, 'quantity' => '5', 'unit_price' => '10000.0000']],
                null,
                'ft20-retry-after-rollback',
            );
            $this->fail('Failure injection harus gagal.');
        } catch (RuntimeException) {
            // Diharapkan rollback penuh.
        }

        $this->assertSame(0, PurchaseDocument::query()->where('business_id', $f['business']->id)->count());
        $this->assertSame(0, PurchaseItem::query()->count());
        $this->assertSame(0, StockMovement::query()->where('business_id', $f['business']->id)->count());
        $this->assertSame(0, CostEvent::query()->where('business_id', $f['business']->id)->count());
        $this->assertSame(0, CashMovement::query()->where('business_id', $f['business']->id)->count());

        // Retry dengan kunci yang sama setelah rollback harus berhasil bersih.
        $posted = $this->app->make(PurchaseService::class)->create(
            $f['actor'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '0',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '5', 'unit_price' => '10000.0000']],
            null,
            'ft20-retry-after-rollback',
        );

        $this->assertSame(1, PurchaseDocument::query()->where('business_id', $f['business']->id)->count());
        $this->assertSame('50000.0000', (string) $posted->total_amount);
    }

    public function test_historical_snapshots_remain_immutable_after_master_updates(): void
    {
        $f = $this->fixture();

        $purchase = $this->app->make(PurchaseService::class)->create(
            $f['actor'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '0',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '4', 'unit_price' => '10000.0000']],
            null,
            'ft20-snap-pur',
        );

        $sale = $this->app->make(SaleService::class)->create(
            $f['actor'],
            $f['location'],
            '2026-12-10',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '2', 'unit_price' => '15000.0000']],
            [['payment_method_id' => $f['method']->id, 'account_id' => $f['account']->id, 'amount' => '30000.0000', 'cash_received' => '30000.0000']],
            'ft20-snap-sale',
        );

        // Ubah seluruh master: nama produk, SKU, nama satuan, harga jual, harga beli.
        $f['product']->update(['name' => 'Nama Baru Setelah Transaksi', 'sku' => 'SKU-CHANGED']);
        $f['unit']->update(['name' => 'Satuan Berubah']);
        $f['productUnit']->update(['sale_price' => '99000.0000', 'purchase_price' => '88000.0000']);

        $purchaseItem = $purchase->items->firstOrFail()->fresh();
        $saleItem = $sale->items->firstOrFail()->fresh();

        $this->assertSame('Barang FT20 A', $purchaseItem->product_name_snapshot);
        $this->assertSame('SKU-FT20-A', $purchaseItem->sku_snapshot);
        $this->assertSame('Pcs', $purchaseItem->unit_name_snapshot);
        $this->assertSame('10000.0000', (string) $purchaseItem->unit_price);

        $this->assertSame('Barang FT20 A', $saleItem->product_name_snapshot);
        $this->assertSame('SKU-FT20-A', $saleItem->sku_snapshot);
        $this->assertSame('Pcs', $saleItem->unit_name_snapshot);
        $this->assertSame('15000.0000', (string) $saleItem->unit_price_snapshot);
        $this->assertSame('10000.00000000', (string) $saleItem->hpp_unit_cost_snapshot);
        $this->assertSame('20000.0000', (string) $saleItem->hpp_total_snapshot);
    }

    public function test_full_reconciliation_across_purchase_sale_and_expense(): void
    {
        $f = $this->fixture();

        $cashService = $this->app->make(CashService::class);
        $cashService->recordOpeningBalance($f['actor'], $f['account'], '200000.0000', '2026-12-09');

        // 1. Beli 10 PCS @ 10.000 + ongkir 5.000 = 105.000 (HPP 10.500/PCS).
        $this->app->make(PurchaseService::class)->create(
            $f['actor'],
            $f['location'],
            $f['supplier'],
            $f['account'],
            '2026-12-10',
            '5000.0000',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '10', 'unit_price' => '10000.0000']],
            null,
            'ft20-rec-pur',
        );

        // 2. Jual 4 PCS @ 15.000 = 60.000 (HPP keluar 42.000).
        $this->app->make(SaleService::class)->create(
            $f['actor'],
            $f['location'],
            '2026-12-10',
            [['product_unit_id' => $f['productUnit']->id, 'quantity' => '4', 'unit_price' => '15000.0000']],
            [['payment_method_id' => $f['method']->id, 'account_id' => $f['account']->id, 'amount' => '60000.0000', 'cash_received' => '100000.0000']],
            'ft20-rec-sale',
        );

        // 3. Biaya operasional 15.000.
        $expenseCategory = ExpenseCategory::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $f['business']->id,
            'code' => 'EXP-LISTRIK',
            'name' => 'Listrik',
            'is_active' => true,
        ]);

        $this->app->make(ExpenseService::class)->create(
            $f['actor'],
            $expenseCategory,
            $f['account'],
            '2026-12-10',
            '15000.0000',
            'Bayar listrik toko',
            'ft20-rec-exp',
        );

        // Rekonsiliasi stok & valuasi: 10 - 4 = 6 PCS, nilai 105.000 - 42.000 = 63.000.
        $balance = InventoryBalance::query()
            ->where('location_id', $f['location']->id)
            ->where('product_id', $f['product']->id)
            ->firstOrFail();

        $sumQtyDelta = InventoryMath::qty(
            StockMovement::query()->where('location_id', $f['location']->id)->where('product_id', $f['product']->id)->sum('quantity_delta') ?: '0',
        );
        $sumValDelta = InventoryMath::value(
            StockMovement::query()->where('location_id', $f['location']->id)->where('product_id', $f['product']->id)->sum('value_delta') ?: '0',
        );

        $this->assertSame('6.000000', (string) $balance->quantity);
        $this->assertSame((string) $sumQtyDelta, (string) $balance->quantity);
        $this->assertSame('63000.0000', (string) $balance->inventory_value);
        $this->assertSame((string) $sumValDelta, (string) $balance->inventory_value);

        // Rekonsiliasi HPP penjualan vs stock_movements keluar.
        $sumSaleHpp = InventoryMath::value(SaleItem::query()->sum('hpp_total_snapshot') ?: '0');
        $sumIssueValue = InventoryMath::value(
            StockMovement::query()->where('movement_type', StockMovement::TYPE_ISSUE)->sum('value_delta') ?: '0',
        )->abs();
        $this->assertSame('42000.0000', (string) $sumSaleHpp);
        $this->assertSame((string) $sumIssueValue, (string) $sumSaleHpp);

        // Rekonsiliasi kas: 200.000 - 105.000 + 60.000 - 15.000 = 140.000 (kembalian 40.000 bukan kas masuk).
        $this->assertSame('140000.0000', (string) $cashService->balanceOf($f['account']));
    }

    private function fakeQueryException(string $sqlState, string $message): QueryException
    {
        $pdo = new PDOException($message);
        $pdo->errorInfo = [$sqlState, 0, $message];

        return new QueryException('pgsql', 'SELECT 1', [], $pdo);
    }

    /**
     * @return array{
     *     business: Business,
     *     location: Location,
     *     actor: User,
     *     supplier: Supplier,
     *     account: Account,
     *     method: PaymentMethod,
     *     unit: Unit,
     *     product: Product,
     *     productUnit: ProductUnit
     * }
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'FT20-'.Str::upper(Str::random(4)),
            'name' => 'Toko FT20',
            'timezone' => 'Asia/Jakarta',
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-1',
            'name' => 'Toko Utama',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Kasir FT20',
            'email' => Str::uuid().'@ft20.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $supplier = Supplier::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'SUP-FT20',
            'name' => 'Pemasok FT20',
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'KAS-FT20',
            'name' => 'Kas Utama',
            'account_type' => Account::TYPE_CASH,
            'is_active' => true,
        ]);

        $method = PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'TUNAI',
            'name' => 'Tunai',
            'method_type' => PaymentMethod::TYPE_CASH,
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'Pcs',
            'allows_decimal' => false,
        ]);

        $p = $this->makeProduct($business, $unit, 'SKU-FT20-A', 'Barang FT20 A', '15000.0000');

        return [
            'business' => $business,
            'location' => $location,
            'actor' => $actor,
            'supplier' => $supplier,
            'account' => $account,
            'method' => $method,
            'unit' => $unit,
            'product' => $p['product'],
            'productUnit' => $p['productUnit'],
        ];
    }

    /**
     * @return array{product: Product, productUnit: ProductUnit}
     */
    private function makeProduct(Business $business, Unit $unit, string $sku, string $name, string $salePrice): array
    {
        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => $sku,
            'name' => $name,
            'is_active' => true,
        ]);

        $productUnit = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'purchase_price' => '10000.0000',
            'sale_price' => $salePrice,
            'is_active' => true,
        ]);

        return ['product' => $product, 'productUnit' => $productUnit];
    }
}
