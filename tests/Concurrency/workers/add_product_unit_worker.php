<?php

/**
 * Worker penambahan satuan kemasan untuk test concurrency C5.
 *
 * Dua proses menambahkan satuan yang sama pada produk yang sama secara
 * bersamaan. Invarian: tidak ada duplikasi baris (product_id, unit_id).
 *
 * Argumen:
 *   1. product_id
 *   2. user_id
 *   3. unit_id yang diperebutkan
 *   4. faktor konversi
 *   5. path direktori barrier
 *   6. jumlah partisipan
 *   7. path file hasil (JSON)
 */

use App\Exceptions\DomainException;
use App\Models\Product;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../../vendor/autoload.php';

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

[$script, $productId, $userId, $unitId, $factor, $barrierDir, $participants, $resultFile] = $argv;

$participants = (int) $participants;

$write = function (array $payload) use ($resultFile): void {
    file_put_contents($resultFile, json_encode($payload));
};

try {
    touch($barrierDir.'/ready-'.getmypid());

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

    /** @var Product $product */
    $product = Product::query()->whereKey($productId)->firstOrFail();

    app(ProductService::class)->addUnit($actor, $product, $unitId, $factor);

    $write([
        'outcome' => 'added',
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
