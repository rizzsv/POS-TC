<?php

/**
 * Worker inisialisasi saldo awal untuk test concurrency FT-07.
 *
 * Beberapa proses memposting saldo awal secara bersamaan dengan kombinasi
 * idempotency key dan produk yang sengaja dibuat untuk saling bertabrakan.
 * Invarian yang diuji:
 *
 * - Kunci idempotency yang sama tidak menghasilkan mutasi ganda.
 * - Dua proses yang membuat baris saldo baru sekaligus tidak gagal permanen
 *   dan tidak menghasilkan ledger ganda.
 * - Ledger tetap konsisten dengan saldo.
 *
 * Argumen:
 *   1. user_id
 *   2. location_id
 *   3. daftar product_id dipisah koma
 *   4. idempotency key
 *   5. kuantitas per produk
 *   6. path direktori barrier
 *   7. jumlah partisipan
 *   8. path file hasil (JSON)
 */

use App\Exceptions\DomainException;
use App\Models\Location;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Contracts\Console\Kernel;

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

[$script, $userId, $locationId, $productIds, $key, $quantity, $barrierDir, $participants, $output] = $argv;

$user = User::query()->findOrFail($userId);
$location = Location::query()->findOrFail($locationId);

$products = explode(',', $productIds);

$lines = array_map(static fn (string $id): array => [
    'product_id' => $id,
    'quantity' => $quantity,
    'inventory_value' => (string) ((float) $quantity * 1000),
    'physical_date' => now()->format('Y-m-d'),
], $products);

// Barrier berbasis berkas: semua proses menunggu sampai jumlah peserta
// lengkap, sehingga eksekusi benar-benar bersamaan.
$slot = tempnam($barrierDir, 'p');
file_put_contents($slot, (string) getmypid());

$deadline = microtime(true) + 20;
while (count(glob($barrierDir.'/p*')) < (int) $participants && microtime(true) < $deadline) {
    usleep(5_000);
}

$result = ['outcome' => 'error', 'error' => null, 'movement_ids' => []];

try {
    $movements = $app->make(InventoryService::class)->initializeOpeningStock(
        $user,
        $location,
        $lines,
        $key,
    );

    $result['outcome'] = 'posted';
    $result['movement_ids'] = array_map(static fn ($m): string => $m->id, $movements);
} catch (DomainException $e) {
    // Domain error adalah hasil yang sah pada race idempotency.
    $result['outcome'] = 'rejected';
    $result['code'] = $e->errorCode;
    $result['error'] = $e->getMessage();
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

file_put_contents($output, json_encode($result, JSON_UNESCAPED_UNICODE));

@unlink($slot);
