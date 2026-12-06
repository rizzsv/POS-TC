<?php

namespace Tests\Concurrency;

use App\Models\Business;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pembuktian concurrency C5 pada satuan kemasan.
 *
 * Dua proses PHP terpisah dengan koneksi sendiri menambahkan satuan yang
 * sama pada produk yang sama secara bersamaan. Invarian: tepat satu baris
 * `product_units` untuk pasangan (product_id, unit_id), tanpa HTTP 500 dan
 * tanpa exception mentah.
 */
class ProductUnitConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_add_unit_calls_create_exactly_one_row(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        [$actor, $product, $unit] = $this->fixture();

        $barrierDir = sys_get_temp_dir().'/unit-race-'.Str::random(8);
        mkdir($barrierDir, 0777, true);

        $worker = __DIR__.'/workers/add_product_unit_worker.php';

        $handles = [
            $this->spawn($worker, $product->id, $actor->id, $unit->id, '12', $barrierDir, 2, $barrierDir.'/result-1.json'),
            $this->spawn($worker, $product->id, $actor->id, $unit->id, '12', $barrierDir, 2, $barrierDir.'/result-2.json'),
        ];

        array_map(fn ($h) => $this->waitFor($h), $handles);

        $results = [
            json_decode((string) file_get_contents($barrierDir.'/result-1.json'), true),
            json_decode((string) file_get_contents($barrierDir.'/result-2.json'), true),
        ];

        foreach ($results as $result) {
            $this->assertNotSame('error', $result['outcome'], 'Worker gagal mentah: '.json_encode($result));
        }

        $outcomes = array_column($results, 'outcome');
        sort($outcomes);

        $this->assertSame(['added', 'rejected'], $outcomes, 'Hasil: '.json_encode($results));

        $rejected = $results[0]['outcome'] === 'rejected' ? $results[0] : $results[1];
        $this->assertSame('PRODUCT_UNIT_DUPLICATE', $rejected['code']);
        $this->assertSame(422, $rejected['status']);

        // Kondisi akhir diperiksa langsung dari PostgreSQL.
        $this->assertSame(
            1,
            DB::table('product_units')
                ->where('product_id', $product->id)
                ->where('unit_id', $unit->id)
                ->count(),
            'Hanya satu baris satuan yang boleh tersimpan',
        );

        array_map('unlink', glob($barrierDir.'/*') ?: []);
        rmdir($barrierDir);
    }

    /**
     * @return array{0: User, 1: Product, 2: Unit}
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(6)),
            'name' => 'Business Unit Concurrency',
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Aktor Concurrent',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $baseUnit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $packagingUnit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'DUS',
            'name' => 'DUS',
            'allows_decimal' => false,
        ]);

        $product = app(ProductService::class)->create($actor, [
            'base_unit_id' => $baseUnit->id,
            'sku' => 'SKU-UNIT-RACE-'.Str::upper(Str::random(6)),
            'name' => 'Produk Race Satuan',
        ]);

        return [$actor, $product, $packagingUnit];
    }

    /**
     * @return resource
     */
    private function spawn(string $worker, string $productId, string $userId, string $unitId, string $factor, string $barrierDir, int $participants, string $resultFile)
    {
        $command = sprintf(
            '%s %s %s %s %s %s %s %d %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($worker),
            escapeshellarg($productId),
            escapeshellarg($userId),
            escapeshellarg($unitId),
            escapeshellarg($factor),
            escapeshellarg($barrierDir),
            $participants,
            escapeshellarg($resultFile),
        );

        $process = proc_open(
            $command,
            [0 => ['file', '/dev/null', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );

        $this->assertIsResource($process, 'proc_open gagal menjalankan worker');

        return $process;
    }

    /**
     * @param  resource  $process
     */
    private function waitFor($process): void
    {
        $deadline = microtime(true) + 30.0;

        while (microtime(true) < $deadline) {
            if (! proc_get_status($process)['running']) {
                proc_close($process);

                return;
            }
            usleep(20_000);
        }

        proc_terminate($process);
        $this->fail('Worker concurrency melewati batas waktu 30 detik');
    }
}
