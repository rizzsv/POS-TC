<?php

namespace Tests\Concurrency;

use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseDocument;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Services\CashService;
use App\Services\Inventory\InventoryMath;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency pembelian FT-05 pada PostgreSQL asli.
 *
 * Dua pembelian bersamaan pada produk, lokasi, dan akun yang sama, dijalankan
 * 20 kali. Invarian:
 *
 * - nomor dokumen unik (counter dikunci, bukan MAX()+1);
 * - saldo stok = jumlah `quantity_delta` ledger;
 * - nilai persediaan = jumlah `value_delta` ledger;
 * - saldo kas = total mutasi kas;
 * - satu cost event per mutasi stok.
 */
class PurchaseConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_purchases_twenty_times(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $supplier, $account, $productUnit] = $this->fixture();

            $barrierDir = sys_get_temp_dir().'/pur-race-'.Str::random(8);
            mkdir($barrierDir, 0777, true);

            $handles = [
                $this->spawn($actor, $location, $supplier, $account, $productUnit, '10', '1000', 'run-a-'.$attempt, $barrierDir, 2, 1),
                $this->spawn($actor, $location, $supplier, $account, $productUnit, '5', '1300', 'run-b-'.$attempt, $barrierDir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($barrierDir.'/result-1.json'), true),
                json_decode((string) file_get_contents($barrierDir.'/result-2.json'), true),
            ];

            $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));

            $documents = PurchaseDocument::query()->where('business_id', $actor->business_id)->get();
            $numbers = $documents->pluck('document_number')->all();

            $balance = InventoryBalance::query()
                ->where('location_id', $location->id)
                ->where('product_id', $productUnit->product_id)
                ->first();

            // Iterasi berjalan di database yang sama, jadi setiap agregasi
            // dibatasi pada entitas uji iterasi ini agar tidak menjumlahkan
            // sisa iterasi sebelumnya.
            $movements = StockMovement::query()
                ->where('location_id', $location->id)
                ->where('product_id', $productUnit->product_id);

            $sumQty = InventoryMath::qty((clone $movements)->sum('quantity_delta') ?: '0');
            $sumValue = InventoryMath::value((clone $movements)->sum('value_delta') ?: '0');

            $cash = $this->app->make(CashService::class);
            $cashBalance = $cash->balanceOf($account);

            $totalPaid = InventoryMath::value($documents->sum(fn ($d) => (string) $d->total_amount) ?: '0');

            $eventsOk = CostEvent::query()->whereIn('stock_movement_id', (clone $movements)->pluck('id')->all())->count()
                === $movements->count();
            $cashRows = CashMovement::query()
                ->where('account_id', $account->id)
                ->where('source_type', 'purchase')
                ->count();

            $ok = $errored === []
                && $posted === 2
                && count($numbers) === 2
                && count(array_unique($numbers)) === 2
                && $balance !== null
                && (string) InventoryMath::qty($balance->quantity) === (string) $sumQty
                && (string) InventoryMath::value($balance->inventory_value) === (string) $sumValue
                && $eventsOk
                && $cashRows === 2
                && (string) InventoryMath::value($cashBalance->negated()) === (string) $totalPaid;

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'posted' => $posted,
                    'errored' => array_column($errored, 'error'),
                    'numbers' => $numbers,
                    'balance_qty' => $balance === null ? null : (string) $balance->quantity,
                    'sum_qty' => (string) $sumQty,
                    'balance_value' => $balance === null ? null : (string) $balance->inventory_value,
                    'sum_value' => (string) $sumValue,
                    'cash_balance' => (string) $cashBalance,
                    'total_paid' => (string) $totalPaid,
                    'events_ok' => $eventsOk,
                    'cash_rows' => $cashRows,
                ];
            }

            array_map('unlink', glob($barrierDir.'/*') ?: []);
            @rmdir($barrierDir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function spawn(
        User $actor,
        Location $location,
        Supplier $supplier,
        Account $account,
        ProductUnit $productUnit,
        string $quantity,
        string $price,
        string $key,
        string $barrierDir,
        int $participants,
        int $slot,
    ): array {
        $worker = __DIR__.'/workers/purchase_worker.php';

        $command = sprintf(
            'php %s %s %s %s %s %s %s %s %s %s %s %d %s 2>&1',
            escapeshellarg($worker),
            escapeshellarg($actor->id),
            escapeshellarg($location->id),
            escapeshellarg($supplier->id),
            escapeshellarg($account->id),
            escapeshellarg($productUnit->id),
            escapeshellarg($quantity),
            escapeshellarg($price),
            escapeshellarg('2026-12-08'),
            escapeshellarg($key),
            escapeshellarg($barrierDir),
            $participants,
            escapeshellarg($barrierDir.'/result-'.$slot.'.json'),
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
     * @return array{0: User, 1: Location, 2: Supplier, 3: Account, 4: ProductUnit}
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
            'name' => 'Aktor Pembelian',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Lokasi',
            'is_active' => true,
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
            'code' => 'SUP-'.Str::upper(Str::random(4)),
            'name' => 'Pemasok',
            'default_due_days' => 0,
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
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
            'sku' => 'PURR-'.Str::upper(Str::random(6)),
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
            'sale_price' => 0,
        ]);

        return [$actor, $location, $supplier, $account, $productUnit];
    }
}
