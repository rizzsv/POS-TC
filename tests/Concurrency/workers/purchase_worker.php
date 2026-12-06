<?php

/**
 * Worker pembelian untuk test concurrency FT-05.
 *
 * Dua proses menyimpan pembelian secara bersamaan pada produk, lokasi, dan
 * akun yang sama. Invarian yang diuji:
 *
 * - Nomor dokumen tidak bertabrakan (counter dikunci).
 * - Tidak ada lost update pada saldo stok maupun saldo kas.
 * - Ledger, cost event, dan kas konsisten dengan nilai akhir.
 *
 * Argumen:
 *   1. user_id
 *   2. location_id
 *   3. supplier_id
 *   4. account_id
 *   5. product_unit_id
 *   6. kuantitas
 *   7. harga satuan
 *   8. tanggal transaksi
 *   9. idempotency key
 *  10. path direktori barrier
 *  11. jumlah partisipan
 *  12. path file hasil (JSON)
 */

use App\Models\Account;
use App\Models\Location;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchaseService;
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

[$script, $userId, $locationId, $supplierId, $accountId, $productUnitId, $quantity, $price, $date, $key, $barrierDir, $participants, $output] = $argv;

$actor = User::query()->findOrFail($userId);
$location = Location::query()->findOrFail($locationId);
$supplier = Supplier::query()->findOrFail($supplierId);
$account = Account::query()->findOrFail($accountId);

$slot = tempnam($barrierDir, 'p');
file_put_contents($slot, (string) getmypid());

$deadline = microtime(true) + 20;
while (count(glob($barrierDir.'/p*')) < (int) $participants && microtime(true) < $deadline) {
    usleep(5_000);
}

$result = ['outcome' => 'error', 'document_number' => null, 'error' => null];

try {
    $document = $app->make(PurchaseService::class)->create(
        $actor,
        $location,
        $supplier,
        $account,
        $date,
        '0',
        [['product_unit_id' => $productUnitId, 'quantity' => $quantity, 'unit_price' => $price]],
        null,
        $key,
    );

    $result['outcome'] = 'posted';
    $result['document_number'] = $document->document_number;
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

file_put_contents($output, json_encode($result, JSON_UNESCAPED_UNICODE));

@unlink($slot);
