<?php

/**
 * Worker posting barang masuk untuk test concurrency FT-08.
 *
 * Dua proses memposting receipt dengan biaya berbeda pada produk yang sama
 * secara bersamaan. Invarian yang diuji:
 *
 * - HPP akhir mencerminkan nilai persediaan otoritatif, bukan hasil terakhir
 *   yang menimpa.
 * - Ledger, saldo, dan cost event tetap konsisten (tidak ada lost update).
 *
 * Argumen:
 *   1. user_id
 *   2. location_id
 *   3. product_id
 *   4. kuantitas
 *   5. nilai persediaan
 *   6. path direktori barrier
 *   7. jumlah partisipan
 *   8. path file hasil (JSON)
 */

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

[$script, $userId, $locationId, $productId, $quantity, $value, $barrierDir, $participants, $output] = $argv;

$user = User::query()->findOrFail($userId);
$location = Location::query()->findOrFail($locationId);

$slot = tempnam($barrierDir, 'p');
file_put_contents($slot, (string) getmypid());

$deadline = microtime(true) + 20;
while (count(glob($barrierDir.'/p*')) < (int) $participants && microtime(true) < $deadline) {
    usleep(5_000);
}

$result = ['outcome' => 'error', 'error' => null];

try {
    $app->make(InventoryService::class)->postReceipt($user, $location, [[
        'product_id' => $productId,
        'quantity' => $quantity,
        'inventory_value' => $value,
        'physical_date' => now()->format('Y-m-d'),
    ]]);

    $result['outcome'] = 'posted';
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

file_put_contents($output, json_encode($result, JSON_UNESCAPED_UNICODE));

@unlink($slot);
