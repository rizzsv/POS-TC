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
use App\Services\Inventory\InventoryMath;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency idempotency pembelian (FT-20) pada PostgreSQL asli.
 *
 * Dua proses terpisah mengirim pembelian identik dengan idempotency key yang
 * sama secara bersamaan lewat barrier berkas. Invarian:
 * - tepat 1 dokumen pembelian tersimpan;
 * - tepat 1 mutasi stok, 1 cost event, dan 1 mutasi kas;
 * - saldo stok dan nilai persediaan mencerminkan tepat 1 pembelian.
 */
class PurchaseIdempotencyConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const REPEATS = 10;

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

    public function test_same_idempotency_key_concurrently_never_duplicates_purchase(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $supplier, $account, $productUnit] = $this->fixture();

            $dir = sys_get_temp_dir().'/pur-idem-'.Str::random(8);
            mkdir($dir, 0777, true);

            $sharedKey = 'pur-idem-shared-'.$attempt;

            $handles = [
                $this->spawn($actor, $location, $supplier, $account, $productUnit, '10', '1000', $sharedKey, $dir, 2, 1),
                $this->spawn($actor, $location, $supplier, $account, $productUnit, '10', '1000', $sharedKey, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($dir.'/result-1.json'), true),
                json_decode((string) file_get_contents($dir.'/result-2.json'), true),
            ];

            $docCount = PurchaseDocument::query()->where('business_id', $actor->business_id)->count();
            $movementCount = StockMovement::query()->where('business_id', $actor->business_id)->count();
            $costEventCount = CostEvent::query()->where('business_id', $actor->business_id)->count();
            $cashCount = CashMovement::query()->where('business_id', $actor->business_id)->count();

            $balance = InventoryBalance::query()
                ->where('location_id', $location->id)
                ->where('product_id', $productUnit->product_id)
                ->first();

            $postedCount = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));
            $unexpectedErrors = array_values(array_filter(
                $results,
                fn ($r) => $r['outcome'] === 'error'
                    && ! str_contains((string) ($r['error'] ?? ''), 'sedang diproses'),
            ));

            $ok = $docCount === 1
                && $movementCount === 1
                && $costEventCount === 1
                && $cashCount === 1
                && $postedCount >= 1
                && $unexpectedErrors === []
                && $balance !== null
                && (string) InventoryMath::qty($balance->quantity) === '10.000000'
                && (string) InventoryMath::value($balance->inventory_value) === '10000.0000';

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'doc_count' => $docCount,
                    'movement_count' => $movementCount,
                    'cost_event_count' => $costEventCount,
                    'cash_count' => $cashCount,
                    'balance_qty' => $balance?->quantity,
                    'results' => $results,
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * @return array{0: User, 1: Location, 2: Supplier, 3: Account, 4: ProductUnit}
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'PID-'.Str::upper(Str::random(4)),
            'name' => 'Toko Concurrency',
            'timezone' => 'Asia/Jakarta',
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-1',
            'name' => 'Gudang',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Admin',
            'email' => Str::uuid().'@pid.test',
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
            'code' => 'SUP-1',
            'name' => 'Pemasok',
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'KAS-1',
            'name' => 'Kas',
            'account_type' => Account::TYPE_CASH,
            'is_active' => true,
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'Pcs',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-PID',
            'name' => 'Barang PID',
            'is_active' => true,
        ]);

        $productUnit = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'purchase_price' => '1000.0000',
            'sale_price' => '1500.0000',
            'is_active' => true,
        ]);

        return [$actor, $location, $supplier, $account, $productUnit];
    }

    /**
     * @return resource
     */
    private function spawn(
        User $actor,
        Location $location,
        Supplier $supplier,
        Account $account,
        ProductUnit $productUnit,
        string $qty,
        string $price,
        string $key,
        string $barrierDir,
        int $participants,
        int $index,
    ) {
        $worker = base_path('tests/Concurrency/workers/purchase_worker.php');
        $output = $barrierDir.'/result-'.$index.'.json';

        $cmd = [
            PHP_BINARY,
            $worker,
            $actor->id,
            $location->id,
            $supplier->id,
            $account->id,
            $productUnit->id,
            $qty,
            $price,
            '2026-12-10',
            $key,
            $barrierDir,
            (string) $participants,
            $output,
        ];

        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $handle = proc_open($cmd, $descriptors, $pipes);

        if (! is_resource($handle)) {
            $this->fail('Gagal menjalankan worker pembelian.');
        }

        fclose($pipes[0]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return $handle;
    }

    /**
     * @param  resource  $handle
     */
    private function waitFor($handle): void
    {
        proc_close($handle);
    }
}
