<?php

namespace Tests\Concurrency;

use App\Models\Business;
use App\Models\CostEvent;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency costing FT-08 pada PostgreSQL asli.
 *
 * Dua proses memposting barang masuk dengan biaya berbeda pada produk yang
 * sama, dijalankan 20 kali. Invarian: tidak ada lost update — nilai persediaan
 * akhir harus sama dengan jumlah seluruh `value_delta`, dan HPP akhir harus
 * diturunkan dari nilai itu, bukan dari penulis terakhir.
 */
class CostingConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_receipts_with_different_cost_twenty_times(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $product] = $this->fixture();

            $barrierDir = sys_get_temp_dir().'/cost-race-'.Str::random(8);
            mkdir($barrierDir, 0777, true);

            // Dua receipt berbeda biaya pada produk yang sama.
            $handles = [
                $this->spawn($actor, $location, $product, '10', '10000.0000', $barrierDir, 2, 1),
                $this->spawn($actor, $location, $product, '10', '20000.0000', $barrierDir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($barrierDir.'/result-1.json'), true),
                json_decode((string) file_get_contents($barrierDir.'/result-2.json'), true),
            ];

            $errored = array_values(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));

            $balance = InventoryBalance::query()
                ->where('location_id', $location->id)
                ->where('product_id', $product->id)
                ->first();

            $sumQty = InventoryMath::qty(
                StockMovement::query()->where('product_id', $product->id)->sum('quantity_delta') ?: '0',
            );
            $sumValue = InventoryMath::value(
                StockMovement::query()->where('product_id', $product->id)->sum('value_delta') ?: '0',
            );

            $eventsOk = CostEvent::query()->where('product_id', $product->id)->count()
                === StockMovement::query()->where('product_id', $product->id)->count();

            $ok = $errored === []
                && $posted === 2
                && $balance !== null
                && (string) InventoryMath::qty($balance->quantity) === (string) $sumQty
                && (string) InventoryMath::value($balance->inventory_value) === (string) $sumValue
                && (string) $balance->average_unit_cost
                    === (string) InventoryMath::averageCost($sumValue, $sumQty)
                && $eventsOk;

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'posted' => $posted,
                    'errored' => count($errored),
                    'balance_qty' => $balance === null ? null : (string) $balance->quantity,
                    'balance_value' => $balance === null ? null : (string) $balance->inventory_value,
                    'sum_qty' => (string) $sumQty,
                    'sum_value' => (string) $sumValue,
                    'events_ok' => $eventsOk,
                    'results' => $results,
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
        Product $product,
        string $quantity,
        string $value,
        string $barrierDir,
        int $participants,
        int $slot,
    ): array {
        $worker = __DIR__.'/workers/receipt_cost_worker.php';

        $command = sprintf(
            'php %s %s %s %s %s %s %s %d %s 2>&1',
            escapeshellarg($worker),
            escapeshellarg($actor->id),
            escapeshellarg($location->id),
            escapeshellarg($product->id),
            escapeshellarg($quantity),
            escapeshellarg($value),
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
     * @return array{0: User, 1: Location, 2: Product}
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
            'name' => 'Aktor Costing',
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
            'sku' => 'COSTR-'.Str::upper(Str::random(6)),
            'name' => 'Produk Costing Race',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        return [$actor, $location, $product];
    }
}
