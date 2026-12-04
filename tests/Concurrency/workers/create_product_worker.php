<?php

/**
 * Worker pembuatan produk untuk test concurrency SKU.
 *
 * Dijalankan sebagai proses PHP terpisah dengan koneksi database sendiri.
 * Sinkronisasi memakai file barrier sehingga kedua transaksi benar-benar
 * overlap, bukan berjalan bergantian.
 *
 * Argumen:
 *   1. business_id
 *   2. user_id (aktor pemilik business)
 *   3. unit_id (satuan dasar)
 *   4. sku yang diperebutkan
 *   5. path direktori barrier
 *   6. jumlah partisipan
 *   7. path file hasil (JSON)
 *
 * Keluaran: menulis hasil ke file, exit 0 untuk hasil bisnis apa pun,
 * 1 bila terjadi kesalahan tak terduga.
 */

use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';

// Worker wajib memakai database test, tidak pernah database development.
foreach ([
    'APP_ENV' => 'testing',
    'DB_CONNECTION' => 'pgsql',
    'DB_DATABASE' => 'temancanggih_test',
    'DB_URL' => '',
    'CACHE_STORE' => 'array',
    'SESSION_DRIVER' => 'array',
    'QUEUE_CONNECTION' => 'sync',
] as $key => $value) {
    putenv("{$key}={$value}");
    $_ENV[$key] = $value;
    $_SERVER[$key] = $value;
}

$app = require __DIR__.'/../../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

config([
    'database.default' => 'pgsql',
    'database.connections.pgsql.database' => 'temancanggih_test',
    'database.connections.pgsql.url' => null,
]);
DB::purge('pgsql');

[$script, $businessId, $userId, $unitId, $sku, $barrierDir, $participants, $resultFile] = $argv;

$participants = (int) $participants;

$write = function (array $payload) use ($resultFile): void {
    file_put_contents($resultFile, json_encode($payload));
};

try {
    // Fase 1: tandai siap.
    touch($barrierDir.'/ready-'.getmypid());

    // Fase 2: tunggu seluruh partisipan siap.
    $deadline = microtime(true) + 10.0;
    while (microtime(true) < $deadline) {
        if (count(glob($barrierDir.'/ready-*')) >= $participants) {
            break;
        }
        usleep(1000);
    }

    $startedAt = microtime(true);

    /** @var User $actor */
    $actor = User::query()->whereKey($userId)->firstOrFail();

    // Fase 3: pembuatan produk nyata lewat service yang sama dengan aplikasi.
    $product = app(ProductService::class)->create($actor, [
        'base_unit_id' => $unitId,
        'sku' => $sku,
        'name' => 'Produk concurrent '.getmypid(),
    ]);

    $write([
        'outcome' => 'created',
        'product_id' => $product->id,
        'started_at' => $startedAt,
        'finished_at' => microtime(true),
        'pid' => getmypid(),
    ]);

    exit(0);
} catch (DomainException $e) {
    $write([
        'outcome' => 'rejected',
        'code' => $e->errorCode,
        'status' => $e->status,
        'message' => $e->getMessage(),
        'started_at' => $startedAt ?? null,
        'finished_at' => microtime(true),
        'pid' => getmypid(),
    ]);

    exit(0);
} catch (Throwable $e) {
    $write([
        'outcome' => 'error',
        'error' => get_class($e).': '.$e->getMessage(),
        'started_at' => $startedAt ?? null,
        'finished_at' => microtime(true),
        'pid' => getmypid(),
    ]);

    exit(1);
}
