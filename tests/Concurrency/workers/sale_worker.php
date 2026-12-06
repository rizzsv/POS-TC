<?php

/**
 * Worker checkout POS untuk test concurrency FT-10.
 *
 * Dua proses menyelesaikan penjualan secara bersamaan. Invarian:
 *
 * - Stok tidak pernah negatif; hanya sebanyak stok tersedia yang berhasil.
 * - Nomor transaksi unik (counter dikunci).
 * - Saldo stok = jumlah ledger, kas = total penjualan yang berhasil.
 *
 * Argumen:
 *   1. user_id
 *   2. location_id
 *   3. product_unit_id
 *   4. kuantitas
 *   5. payment_method_id
 *   6. account_id
 *   7. idempotency key
 *   8. path direktori barrier
 *   9. jumlah partisipan
 *  10. path file hasil (JSON)
 */

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Location;
use App\Models\PaymentMethod;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\SaleService;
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

[$script, $userId, $locationId, $productUnitId, $quantity, $methodId, $accountId, $key, $barrierDir, $participants, $output] = $argv;

$actor = User::query()->findOrFail($userId);
$location = Location::query()->findOrFail($locationId);
$productUnit = ProductUnit::query()->findOrFail($productUnitId);
$method = PaymentMethod::query()->findOrFail($methodId);
$account = Account::query()->findOrFail($accountId);

$slot = tempnam($barrierDir, 'p');
file_put_contents($slot, (string) getmypid());

$deadline = microtime(true) + 20;
while (count(glob($barrierDir.'/p*')) < (int) $participants && microtime(true) < $deadline) {
    usleep(5_000);
}

$result = ['outcome' => 'error', 'document_number' => null, 'error' => null, 'total' => null];

try {
    $total = bcmul((string) $quantity, (string) $productUnit->sale_price, 4);

    $sale = $app->make(SaleService::class)->create(
        $actor,
        $location,
        '2026-12-09',
        [[
            'product_unit_id' => $productUnit->id,
            'quantity' => $quantity,
            'unit_price' => (string) $productUnit->sale_price,
        ]],
        [[
            'payment_method_id' => $method->id,
            'account_id' => $account->id,
            'amount' => $total,
            'cash_received' => $total,
        ]],
        $key,
    );

    $result['outcome'] = 'posted';
    $result['document_number'] = $sale->document_number;
    $result['total'] = (string) $sale->total_amount;
} catch (DomainException $e) {
    $result['outcome'] = 'rejected';
    $result['code'] = $e->errorCode;
    $result['error'] = $e->getMessage();
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

file_put_contents($output, json_encode($result, JSON_UNESCAPED_UNICODE));

@unlink($slot);
