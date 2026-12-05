<?php

namespace Tests\Concurrency;

use App\Models\Business;
use App\Models\InventoryBalance;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency persediaan FT-07 pada PostgreSQL asli.
 *
 * Setiap skenario dijalankan 20 kali dengan proses terpisah dan barrier
 * berkas, sehingga transaksi benar-benar bersamaan — bukan sekuensial.
 * Kondisi akhir selalu diperiksa langsung dari PostgreSQL.
 *
 * Skenario yang tersedia pada scope FT-07:
 * 1. Dua inisialisasi saldo awal dengan idempotency key SAMA.
 * 2. Dua inisialisasi saldo awal untuk produk yang sama dengan key BERBEDA
 *    (keduanya membuat baris saldo baru sekaligus).
 * 3. Mutasi multi-produk dengan urutan masukan berlawanan.
 *
 * Skenario "dua pengeluaran berebut stok terakhir" TIDAK diuji di sini:
 * FT-07 belum membuka jalur pengeluaran, dan mengarangnya berarti menguji
 * sesuatu yang tidak ada di aplikasi. Item ini tercatat DITUNDA sampai
 * FT-10 tersedia.
 */
class InventoryConcurrencyTest extends TestCase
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
     * Skenario 1: idempotency key sama, dua proses bersamaan.
     */
    public function test_same_idempotency_key_twenty_times_never_duplicates(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $products] = $this->fixture(1);

            $key = 'race-same-'.$attempt;

            $results = $this->race($actor, $location, $products, $key, '5');

            $movements = StockMovement::query()->where('location_id', $location->id)->count();
            $balances = InventoryBalance::query()->where('location_id', $location->id)->count();

            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));
            $rejected = count(array_filter($results, fn ($r) => $r['outcome'] === 'rejected'));
            $errored = count(array_filter($results, fn ($r) => $r['outcome'] === 'error'));

            $ok = $errored === 0
                && $posted >= 1
                && $posted + $rejected === count($results)
                && $movements === 1
                && $balances === 1;

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'posted' => $posted,
                    'rejected' => $rejected,
                    'errored' => $errored,
                    'movements' => $movements,
                    'balances' => $balances,
                    'results' => $results,
                ];
            }
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Skenario 2: key berbeda, produk sama → hanya satu yang boleh menang.
     */
    public function test_same_product_different_keys_twenty_times_never_double_posts(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $products] = $this->fixture(1);

            $handles = [
                $this->spawn($actor, $location, $products, 'race-a-'.$attempt, '5', 2, 1),
                $this->spawn($actor, $location, $products, 'race-b-'.$attempt, '7', 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($this->barrierDir.'/result-1.json'), true),
                json_decode((string) file_get_contents($this->barrierDir.'/result-2.json'), true),
            ];

            $movements = StockMovement::query()->where('location_id', $location->id)->count();
            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));
            $errored = count(array_filter($results, fn ($r) => $r['outcome'] === 'error'));

            $ok = $errored === 0 && $posted === 1 && $movements === 1;

            if (! $ok) {
                $failures[] = compact('attempt', 'posted', 'errored', 'movements', 'results');
            }

            $this->cleanBarrier();
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Skenario 3: dua proses menyentuh dua produk dengan urutan berbeda.
     *
     * Urutan kunci di service diurutkan menurut `product_id`, sehingga kedua
     * proses mengambil kunci dengan urutan sama dan tidak saling menunggu.
     */
    public function test_multi_product_opposite_order_twenty_times(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            [$actor, $location, $products] = $this->fixture(2);

            $forward = $products;
            $reverse = $products->reverse()->values();

            $handles = [
                $this->spawn($actor, $location, $forward, 'order-a-'.$attempt, '4', 2, 1),
                $this->spawn($actor, $location, $reverse, 'order-b-'.$attempt, '6', 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $results = [
                json_decode((string) file_get_contents($this->barrierDir.'/result-1.json'), true),
                json_decode((string) file_get_contents($this->barrierDir.'/result-2.json'), true),
            ];

            $errored = count(array_filter($results, fn ($r) => $r['outcome'] === 'error'));
            $movements = StockMovement::query()->where('location_id', $location->id)->count();

            // Kedua proses menyentuh produk yang sama dengan key berbeda, jadi
            // hanya satu proses yang boleh menulis; yang lain ditolak karena
            // saldo awal sudah terisi.
            $posted = count(array_filter($results, fn ($r) => $r['outcome'] === 'posted'));

            $ok = $errored === 0 && $posted === 1 && $movements === $products->count();

            if (! $ok) {
                $failures[] = compact('attempt', 'posted', 'errored', 'movements', 'results');
            }

            $this->cleanBarrier();
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    // ------------------------------------------------------------- helpers

    private ?string $barrierDir = null;

    /**
     * @param  Collection<int, Product>  $products
     * @return array<int, array<string, mixed>>
     */
    private function race(User $actor, Location $location, $products, string $key, string $quantity): array
    {
        $handles = [
            $this->spawn($actor, $location, $products, $key, $quantity, 2, 1),
            $this->spawn($actor, $location, $products, $key, $quantity, 2, 2),
        ];

        array_map(fn ($h) => $this->waitFor($h), $handles);

        $results = [
            json_decode((string) file_get_contents($this->barrierDir.'/result-1.json'), true),
            json_decode((string) file_get_contents($this->barrierDir.'/result-2.json'), true),
        ];

        $this->cleanBarrier();

        return $results;
    }

    /**
     * @return resource
     */
    private function spawn(User $actor, Location $location, $products, string $key, string $quantity, int $participants, int $slot)
    {
        $this->barrierDir ??= sys_get_temp_dir().'/inv-race-'.Str::random(8);

        if (! is_dir($this->barrierDir)) {
            mkdir($this->barrierDir, 0777, true);
        }

        $worker = __DIR__.'/workers/opening_stock_worker.php';

        $command = sprintf(
            'php %s %s %s %s %s %s %s %d %s 2>&1',
            escapeshellarg($worker),
            escapeshellarg($actor->id),
            escapeshellarg($location->id),
            escapeshellarg($products->pluck('id')->implode(',')),
            escapeshellarg($key),
            escapeshellarg($quantity),
            escapeshellarg($this->barrierDir),
            $participants,
            escapeshellarg($this->barrierDir.'/result-'.$slot.'.json'),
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

    private function cleanBarrier(): void
    {
        if ($this->barrierDir === null) {
            return;
        }

        foreach (glob($this->barrierDir.'/*') ?: [] as $file) {
            @unlink($file);
        }

        @rmdir($this->barrierDir);
        $this->barrierDir = null;
    }

    /**
     * @return array{0: User, 1: Location, 2: Collection<int, Product>}
     */
    private function fixture(int $productCount): array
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
            'name' => 'Aktor Concurrent',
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

        $products = collect();

        for ($i = 1; $i <= $productCount; $i++) {
            $products->push(Product::query()->create([
                'id' => (string) Str::orderedUuid(),
                'business_id' => $business->id,
                'base_unit_id' => $unit->id,
                'sku' => 'INV-'.Str::upper(Str::random(6)),
                'name' => 'Produk '.$i,
                'minimum_stock' => 0,
                'is_active' => true,
            ]));
        }

        return [$actor, $location, $products];
    }
}
