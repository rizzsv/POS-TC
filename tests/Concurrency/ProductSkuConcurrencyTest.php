<?php

namespace Tests\Concurrency;

use App\Models\Business;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pembuktian concurrency nyata pada SKU produk.
 *
 * Dua proses PHP terpisah membuka koneksi masing-masing, menyinkronkan diri
 * lewat file barrier, lalu membuat produk dengan SKU yang sama secara
 * bersamaan. Invarian: tepat satu berhasil, satu lagi ditolak sebagai
 * kesalahan domain (bukan HTTP 500 dan bukan exception mentah).
 *
 * Suite ini memakai phpunit.concurrency.xml (PostgreSQL temancanggih_test).
 */
class ProductSkuConcurrencyTest extends TestCase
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

    public function test_two_simultaneous_creates_with_same_sku_produce_exactly_one_product(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName(), 'Concurrency test wajib PostgreSQL');

        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(6)),
            'name' => 'Business Concurrency',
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

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $sku = 'SKU-RACE-'.Str::upper(Str::random(6));
        $barrierDir = sys_get_temp_dir().'/sku-race-'.Str::random(8);
        mkdir($barrierDir, 0777, true);

        $participants = 2;
        $worker = __DIR__.'/workers/create_product_worker.php';

        $handleOne = $this->spawn($worker, $business->id, $actor->id, $unit->id, $sku, $barrierDir, $participants, $barrierDir.'/result-1.json');
        $handleTwo = $this->spawn($worker, $business->id, $actor->id, $unit->id, $sku, $barrierDir, $participants, $barrierDir.'/result-2.json');

        $this->waitFor($handleOne);
        $this->waitFor($handleTwo);

        $one = json_decode((string) file_get_contents($barrierDir.'/result-1.json'), true);
        $two = json_decode((string) file_get_contents($barrierDir.'/result-2.json'), true);

        // Kedua worker harus menghasilkan keputusan bisnis, bukan error mentah.
        foreach ([$one, $two] as $result) {
            $this->assertNotSame('error', $result['outcome'], 'Worker tidak boleh gagal mentah: '.json_encode($result));
        }

        $outcomes = [$one['outcome'], $two['outcome']];
        sort($outcomes);

        $this->assertSame(
            ['created', 'rejected'],
            $outcomes,
            'Harus tepat satu dibuat dan satu ditolak. Hasil: '.json_encode([$one, $two]),
        );

        // Penolakan harus berupa domain error SKU duplikat, bukan 500.
        $rejected = $one['outcome'] === 'rejected' ? $one : $two;
        $this->assertSame('SKU_DUPLICATE', $rejected['code']);
        $this->assertSame(422, $rejected['status']);

        $this->assertSame(
            1,
            Product::query()->where('sku', $sku)->count(),
            'Hanya satu produk yang boleh tersimpan untuk SKU yang sama',
        );

        // Kejadian overlap nyata: kedua worker hidup pada saat yang sama.
        $created = $one['outcome'] === 'created' ? $one : $two;
        $this->assertGreaterThan(0, min($created['finished_at'], $rejected['finished_at']) - max($created['started_at'], $rejected['started_at']));

        array_map('unlink', glob($barrierDir.'/*') ?: []);
        rmdir($barrierDir);
    }

    /**
     * @return resource
     */
    private function spawn(string $worker, string $businessId, string $userId, string $unitId, string $sku, string $barrierDir, int $participants, string $resultFile)
    {
        $command = sprintf(
            '%s %s %s %s %s %s %s %d %s',
            escapeshellarg(PHP_BINARY),
            escapeshellarg($worker),
            escapeshellarg($businessId),
            escapeshellarg($userId),
            escapeshellarg($unitId),
            escapeshellarg($sku),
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
            $status = proc_get_status($process);
            if (! $status['running']) {
                proc_close($process);

                return;
            }
            usleep(20_000);
        }

        proc_terminate($process);
        $this->fail('Worker concurrency melewati batas waktu 30 detik');
    }
}
