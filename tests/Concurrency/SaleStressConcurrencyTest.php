<?php

namespace Tests\Concurrency;

use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Stress test concurrency POS dengan LEBIH DARI DUA proses (F1).
 *
 * Test concurrency sebelumnya hanya memakai dua proses. Kelas ini menjalankan
 * 3, 5, dan 10 proses bersamaan nyata (proc_open + barrier berkas) pada satu
 * produk, lalu memeriksa seluruh invariant dari database.
 *
 * Yang dibuktikan:
 * - Stok tidak pernah negatif walau lebih banyak proses daripada stok.
 * - Jumlah penjualan yang berhasil tepat sebanyak stok yang tersedia.
 * - Nomor transaksi unik dan tidak ada yang dipakai ulang.
 * - Satu sale = satu set item, satu set pembayaran lengkap, tidak ada parsial.
 * - Saldo stok = jumlah `quantity_delta`, nilai = jumlah `value_delta`.
 * - Kas masuk = total penjualan, per akun.
 * - Setiap mutasi keluar punya tepat satu cost event.
 * - Idempotency: kunci sama pada banyak proses menghasilkan tepat satu sale.
 */
class SaleStressConcurrencyTest extends TestCase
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

    /**
     * N proses berebut stok terbatas: hanya sebanyak stok yang boleh berhasil.
     *
     * @return array<int, array{0: int, 1: int}> [proses, stok]
     */
    public static function stockScenarios(): array
    {
        return [
            '3 proses, stok 2' => [3, 2],
            '5 proses, stok 3' => [5, 3],
            '10 proses, stok 4' => [10, 4],
        ];
    }

    #[DataProvider('stockScenarios')]
    public function test_n_processes_competing_for_limited_stock(int $processes, int $stock): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $repeats = 10;
        $failures = [];

        for ($attempt = 1; $attempt <= $repeats; $attempt++) {
            $f = $this->fixture();
            $this->seedStock($f, (string) $stock);

            $dir = sys_get_temp_dir().'/stress-'.$processes.'-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [];

            for ($slot = 1; $slot <= $processes; $slot++) {
                // Setiap proses memakai kunci idempotency sendiri dan membeli 1 unit.
                $handles[] = $this->spawn($f, '1', "p{$processes}-a{$attempt}-s{$slot}", $dir, $processes, $slot);
            }

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [];

            for ($slot = 1; $slot <= $processes; $slot++) {
                $results[] = json_decode((string) file_get_contents($dir."/result-{$slot}.json"), true);
            }

            $failures[] = $this->inspect($f, $results, $stock, $attempt, $processes);

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], array_values(array_filter($failures)), $this->dumpFailures($failures));
        $this->addToAssertionCount(1);
    }

    /**
     * Idempotency di bawah banyak proses: kunci sama, tepat satu penjualan.
     *
     * @return array<int, array{0: int}>
     */
    public static function idempotencyScenarios(): array
    {
        return [
            '3 proses, kunci sama' => [3],
            '5 proses, kunci sama' => [5],
            '10 proses, kunci sama' => [10],
        ];
    }

    #[DataProvider('idempotencyScenarios')]
    public function test_n_processes_with_same_idempotency_key(int $processes): void
    {
        $repeats = 10;
        $failures = [];

        for ($attempt = 1; $attempt <= $repeats; $attempt++) {
            $f = $this->fixture();
            $this->seedStock($f, '20');

            $dir = sys_get_temp_dir().'/stress-idem-'.$processes.'-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [];
            $key = 'same-key-'.$attempt;

            for ($slot = 1; $slot <= $processes; $slot++) {
                $handles[] = $this->spawn($f, '2', $key, $dir, $processes, $slot);
            }

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [];

            for ($slot = 1; $slot <= $processes; $slot++) {
                $results[] = json_decode((string) file_get_contents($dir."/result-{$slot}.json"), true);
            }

            $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
            $sales = Sale::query()->where('business_id', $f['business']->id)->count();
            $issue = StockMovement::query()
                ->where('location_id', $f['location']->id)
                ->where('movement_type', 'issue')
                ->count();
            $cash = CashMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('source_type', 'sale')
                ->count();
            $payments = SalePayment::query()
                ->whereIn('sale_id', Sale::query()->where('business_id', $f['business']->id)->pluck('id')->all())
                ->count();
            $balance = InventoryBalance::query()
                ->where('location_id', $f['location']->id)
                ->where('product_id', $f['product']->id)
                ->first();

            $ok = $errored === []
                && $sales === 1
                && $issue === 1
                && $cash === 1
                && $payments === 1
                && $balance !== null
                && (string) InventoryMath::qty($balance->quantity) === '18.000000';

            if (! $ok) {
                $failures[] = [
                    'processes' => $processes,
                    'attempt' => $attempt,
                    'sales' => $sales,
                    'issue' => $issue,
                    'cash' => $cash,
                    'payments' => $payments,
                    'balance_qty' => $balance === null ? null : (string) $balance->quantity,
                    'errored' => array_column($errored, 'error'),
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, $this->dumpFailures($failures));
        $this->addToAssertionCount(1);
    }

    /**
     * N proses dengan stok cukup: semua berhasil, tidak ada yang hilang.
     *
     * @return array<int, array{0: int, 1: int}>
     */
    public static function successScenarios(): array
    {
        return [
            '3 proses, stok cukup' => [3, 5],
            '5 proses, stok cukup' => [5, 10],
            '10 proses, stok cukup' => [10, 20],
        ];
    }

    #[DataProvider('successScenarios')]
    public function test_n_processes_with_sufficient_stock_all_succeed(int $processes, int $stock): void
    {
        $repeats = 5;
        $failures = [];

        for ($attempt = 1; $attempt <= $repeats; $attempt++) {
            $f = $this->fixture();
            $this->seedStock($f, (string) $stock);

            $dir = sys_get_temp_dir().'/stress-ok-'.$processes.'-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [];

            for ($slot = 1; $slot <= $processes; $slot++) {
                $handles[] = $this->spawn($f, '1', "ok{$processes}-a{$attempt}-s{$slot}", $dir, $processes, $slot);
            }

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [];

            for ($slot = 1; $slot <= $processes; $slot++) {
                $results[] = json_decode((string) file_get_contents($dir."/result-{$slot}.json"), true);
            }

            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));
            $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));

            $failures[] = $this->inspect($f, $results, $stock, $attempt, $processes, expectedSales: $processes);

            if ($posted !== $processes || $errored !== []) {
                $failures[] = [
                    'processes' => $processes,
                    'attempt' => $attempt,
                    'posted' => $posted,
                    'errored' => array_column($errored, 'error'),
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], array_values(array_filter($failures)), $this->dumpFailures($failures));
        $this->addToAssertionCount(1);
    }

    // ------------------------------------------------- pemeriksaan invariant

    /**
     * Memeriksa seluruh invariant ledger setelah satu putaran stress.
     *
     * @param  array<string, mixed>  $f
     * @param  array<int, array<string, mixed>>  $results
     * @return array<string, mixed>|null null bila semua invariant terpenuhi
     */
    private function inspect(array $f, array $results, int $stock, int $attempt, int $processes, ?int $expectedSales = null): ?array
    {
        $businessId = (string) $f['business']->id;
        $locationId = (string) $f['location']->id;
        $productId = (string) $f['product']->id;

        $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
        $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));

        $sales = Sale::query()->where('business_id', $businessId)->count();
        $expected = $expectedSales ?? $stock;

        $balance = InventoryBalance::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->first();

        $sumQty = InventoryMath::qty(StockMovement::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->sum('quantity_delta') ?: '0');

        $sumValue = InventoryMath::value(StockMovement::query()
            ->where('location_id', $locationId)
            ->where('product_id', $productId)
            ->sum('value_delta') ?: '0');

        $numbers = Sale::query()->where('business_id', $businessId)->pluck('document_number')->all();

        $saleIds = Sale::query()->where('business_id', $businessId)->pluck('id')->all();
        $itemsPerSale = SaleItem::query()->selectRaw('sale_id, count(*) as c')
            ->whereIn('sale_id', $saleIds)->groupBy('sale_id')->pluck('c', 'sale_id');
        $paymentsPerSale = SalePayment::query()->selectRaw('sale_id, count(*) as c')
            ->whereIn('sale_id', $saleIds)->groupBy('sale_id')->pluck('c', 'sale_id');

        $totalSales = InventoryMath::value(Sale::query()->where('business_id', $businessId)->sum('total_amount') ?: '0');
        $cashIn = InventoryMath::value(CashMovement::query()
            ->where('business_id', $businessId)
            ->where('source_type', 'sale')
            ->sum('amount') ?: '0');

        $issueCount = StockMovement::query()
            ->where('location_id', $locationId)
            ->where('movement_type', 'issue')
            ->count();
        $issueIds = StockMovement::query()
            ->where('location_id', $locationId)
            ->where('movement_type', 'issue')
            ->pluck('id')->all();
        $eventCount = CostEvent::query()->whereIn('stock_movement_id', $issueIds)->count();

        $cashBalance = $this->app->make(CashService::class)->balanceOf($f['account']);

        $checks = [
            'errored' => $errored === [] ? null : array_column($errored, 'error'),
            'sales_count' => $sales === $expected ? null : ['expected' => $expected, 'actual' => $sales],
            'posted' => $posted === $expected ? null : ['expected' => $expected, 'actual' => $posted],
            'unique_numbers' => count($numbers) === count(array_unique($numbers)) ? null : $numbers,
            'balance_exists' => $balance !== null ? null : 'missing',
            'balance_not_negative' => $balance !== null && ! (string) $balance->quantity !== '' && ! str_starts_with((string) $balance->quantity, '-') ? null : 'negative',
            'qty_matches_ledger' => $balance !== null && (string) $balance->quantity === (string) $sumQty ? null : ['balance' => $balance === null ? null : (string) $balance->quantity, 'sum' => (string) $sumQty],
            'value_matches_ledger' => $balance !== null && (string) $balance->inventory_value === (string) $sumValue ? null : ['balance' => $balance === null ? null : (string) $balance->inventory_value, 'sum' => (string) $sumValue],
            'items_per_sale' => $itemsPerSale->count() === $sales && $itemsPerSale->every(fn ($c) => (int) $c === 1) ? null : $itemsPerSale->all(),
            'payments_per_sale' => $paymentsPerSale->count() === $sales && $paymentsPerSale->every(fn ($c) => (int) $c === 1) ? null : $paymentsPerSale->all(),
            'cash_matches_sales' => (string) $totalSales === (string) $cashIn ? null : ['sales' => (string) $totalSales, 'cash' => (string) $cashIn],
            'cost_event_per_issue' => $eventCount === $issueCount ? null : ['events' => $eventCount, 'issues' => $issueCount],
            // Kas tidak punya saldo awal di fixture ini, sehingga saldo harus
            // sama dengan jumlah seluruh penerimaan penjualan.
            'cash_balance' => (string) $cashIn === (string) $cashBalance ? null : ['cash_in' => (string) $cashIn, 'balance' => (string) $cashBalance],
        ];

        $failed = array_filter($checks, fn ($v) => $v !== null);

        if ($failed === []) {
            return null;
        }

        return [
            'processes' => $processes,
            'attempt' => $attempt,
            'stock' => $stock,
            'failed' => $failed,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>|null>  $failures
     */
    private function dumpFailures(array $failures): string
    {
        return 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    // --------------------------------------------------------------- helper

    /**
     * @param  array<string, mixed>  $f
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function spawn(array $f, string $qty, string $key, string $dir, int $participants, int $slot): array
    {
        $worker = __DIR__.'/workers/sale_worker.php';

        $command = sprintf(
            'php %s %s %s %s %s %s %s %s %s %d %s 2>&1',
            escapeshellarg($worker),
            escapeshellarg($f['actor']->id),
            escapeshellarg($f['location']->id),
            escapeshellarg($f['productUnit']->id),
            escapeshellarg($qty),
            escapeshellarg($f['method']->id),
            escapeshellarg($f['account']->id),
            escapeshellarg($key),
            escapeshellarg($dir),
            $participants,
            escapeshellarg($dir.'/result-'.$slot.'.json'),
        );

        $process = proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        return [$process, $pipes];
    }

    /**
     * @param  array{0: resource, 1: array<int, resource>}  $handle
     */
    private function waitFor(array $handle): void
    {
        [$process, $pipes] = $handle;

        foreach ($pipes as $pipe) {
            stream_get_contents($pipe);
            fclose($pipe);
        }

        proc_close($process);
    }

    /**
     * @param  array<string, mixed>  $f
     */
    private function seedStock(array $f, string $quantity): void
    {
        $value = InventoryMath::value(InventoryMath::of($quantity)->multipliedBy('1000'));

        $this->app->make(InventoryService::class)->postReceipt(
            $f['actor'], $f['location'],
            [[
                'product_id' => $f['product']->id,
                'quantity' => $quantity,
                'inventory_value' => (string) $value,
                'physical_date' => '2026-12-09',
            ]],
            'seed-'.Str::random(8),
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Kasir',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Toko',
            'is_active' => true,
        ]);

        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
            'is_active' => true,
        ]);

        $method = PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PM-'.Str::upper(Str::random(4)),
            'name' => 'Tunai',
            'method_type' => 'cash',
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'STR-'.Str::upper(Str::random(6)),
            'name' => 'Produk Stress',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $productUnit = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => '1000',
        ]);

        return compact('business', 'actor', 'location', 'account', 'method', 'product', 'productUnit');
    }
}
