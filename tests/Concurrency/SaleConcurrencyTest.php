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
use App\Models\SalePayment;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency checkout FT-10 pada PostgreSQL asli.
 *
 * Skenario dijalankan 20 kali dengan proses terpisah dan barrier berkas,
 * sehingga transaksi benar-benar bersamaan. Kondisi akhir selalu diperiksa
 * langsung dari PostgreSQL.
 */
class SaleConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const REPEATS = 20;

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
     * Dua kasir berebut stok terakhir: hanya satu yang boleh berhasil.
     */
    public function test_two_checkouts_competing_for_last_stock_twenty_times(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            // Stok 1, dua checkout masing-masing minta 1.
            $this->app->make(InventoryService::class)->postReceipt(
                $f['actor'], $f['location'],
                [['product_id' => $f['product']->id, 'quantity' => '1', 'inventory_value' => '1000.0000', 'physical_date' => '2026-12-09']],
                'seed-race',
            );

            $dir = sys_get_temp_dir().'/sale-race-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '1', 'race-a-'.$attempt, $dir, 2, 1),
                $this->spawn($f, '1', 'race-b-'.$attempt, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($dir.'/result-1.json'), true),
                json_decode((string) file_get_contents($dir.'/result-2.json'), true),
            ];

            $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));

            $balance = InventoryBalance::query()
                ->where('location_id', $f['location']->id)
                ->where('product_id', $f['product']->id)
                ->first();

            $ok = $errored === []
                && $posted === 1
                && $balance !== null
                && (string) InventoryMath::qty($balance->quantity) === '0.000000';

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'posted' => $posted,
                    'errored' => array_column($errored, 'error'),
                    'balance_qty' => $balance === null ? null : (string) $balance->quantity,
                    'results' => $results,
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Dua checkout bersamaan dengan idempotency key sama: tidak boleh ada dua
     * penjualan, dua mutasi stok, atau dua mutasi kas.
     */
    public function test_same_idempotency_key_concurrently_twenty_times(): void
    {
        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            $this->app->make(InventoryService::class)->postReceipt(
                $f['actor'], $f['location'],
                [['product_id' => $f['product']->id, 'quantity' => '20', 'inventory_value' => '20000.0000', 'physical_date' => '2026-12-09']],
                'seed-dup',
            );

            $dir = sys_get_temp_dir().'/sale-key-'.Str::random(8);
            mkdir($dir, 0777, true);

            $key = 'same-key-'.$attempt;

            $handles = [
                $this->spawn($f, '2', $key, $dir, 2, 1),
                $this->spawn($f, '2', $key, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = json_decode((string) file_get_contents($dir.'/result-1.json'), true);

            $sales = Sale::query()->where('business_id', $f['business']->id)->count();
            $issue = StockMovement::query()
                ->where('location_id', $f['location']->id)
                ->where('movement_type', 'issue')
                ->count();
            $cash = CashMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('source_type', 'sale')
                ->count();

            $ok = $sales === 1 && $issue === 1 && $cash === 1;

            if (! $ok) {
                $failures[] = compact('attempt', 'sales', 'issue', 'cash') + ['sample' => $results];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Nomor transaksi yang dibuat bersamaan tidak boleh bertabrakan.
     */
    public function test_concurrent_document_numbers_are_unique_twenty_times(): void
    {
        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            $this->app->make(InventoryService::class)->postReceipt(
                $f['actor'], $f['location'],
                [['product_id' => $f['product']->id, 'quantity' => '100', 'inventory_value' => '100000.0000', 'physical_date' => '2026-12-09']],
                'seed-num',
            );

            $dir = sys_get_temp_dir().'/sale-num-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '1', 'num-a-'.$attempt, $dir, 3, 1),
                $this->spawn($f, '1', 'num-b-'.$attempt, $dir, 3, 2),
                $this->spawn($f, '1', 'num-c-'.$attempt, $dir, 3, 3),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $numbers = Sale::query()
                ->where('business_id', $f['business']->id)
                ->pluck('document_number')
                ->all();

            $ok = count($numbers) === 3 && count(array_unique($numbers)) === 3;

            if (! $ok) {
                $failures[] = ['attempt' => $attempt, 'numbers' => $numbers];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Setelah race, seluruh efek harus konsisten: saldo stok = ledger,
     * kas = total penjualan, satu cost event per mutasi keluar.
     */
    public function test_race_leaves_consistent_ledgers_twenty_times(): void
    {
        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            $this->app->make(InventoryService::class)->postReceipt(
                $f['actor'], $f['location'],
                [['product_id' => $f['product']->id, 'quantity' => '5', 'inventory_value' => '5000.0000', 'physical_date' => '2026-12-09']],
                'seed-cons',
            );

            $dir = sys_get_temp_dir().'/sale-cons-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '2', 'cons-a-'.$attempt, $dir, 2, 1),
                $this->spawn($f, '2', 'cons-b-'.$attempt, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $balance = InventoryBalance::query()
                ->where('location_id', $f['location']->id)
                ->where('product_id', $f['product']->id)
                ->sole();

            $sumQty = InventoryMath::qty(StockMovement::query()
                ->where('location_id', $f['location']->id)
                ->where('product_id', $f['product']->id)
                ->sum('quantity_delta') ?: '0');

            $sumValue = InventoryMath::value(StockMovement::query()
                ->where('location_id', $f['location']->id)
                ->where('product_id', $f['product']->id)
                ->sum('value_delta') ?: '0');

            // Iterasi berjalan di database yang sama: setiap agregasi dibatasi
            // pada entitas uji iterasi ini agar tidak menjumlahkan sisa iterasi
            // sebelumnya.
            $saleIds = Sale::query()->where('business_id', $f['business']->id)->pluck('id')->all();

            $totalSales = InventoryMath::value(Sale::query()
                ->where('business_id', $f['business']->id)
                ->sum('total_amount') ?: '0');

            $cashIn = InventoryMath::value(CashMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('account_id', $f['account']->id)
                ->where('source_type', 'sale')
                ->sum('amount') ?: '0');

            $issueCount = StockMovement::query()
                ->where('location_id', $f['location']->id)
                ->where('movement_type', 'issue')
                ->count();

            $eventCount = CostEvent::query()
                ->where('location_id', $f['location']->id)
                ->count();

            $ok = (string) $balance->quantity === (string) $sumQty
                && (string) $balance->inventory_value === (string) $sumValue
                && (string) $totalSales === (string) $cashIn
                && $eventCount >= $issueCount
                && ! str_starts_with((string) $balance->quantity, '-')
                && SalePayment::query()->whereIn('sale_id', $saleIds)->count() === count($saleIds);

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'balance_qty' => (string) $balance->quantity,
                    'sum_qty' => (string) $sumQty,
                    'balance_value' => (string) $balance->inventory_value,
                    'sum_value' => (string) $sumValue,
                    'sales_total' => (string) $totalSales,
                    'cash_in' => (string) $cashIn,
                    'payments' => SalePayment::query()->count(),
                    'sales' => Sale::query()->count(),
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    // --------------------------------------------------------- helpers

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
            'sku' => 'SLR-'.Str::upper(Str::random(6)),
            'name' => 'Produk Race',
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
