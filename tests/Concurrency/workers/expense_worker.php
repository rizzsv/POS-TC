<?php

/**
 * Worker pencatatan biaya untuk test concurrency FT-15.
 *
 * Beberapa proses mencatat biaya bersamaan: idempotency key sama (uji
 * deduplikasi) atau berbeda (uji penomoran dan konsistensi ledger).
 *
 * Argumen:
 *   1. user_id
 *   2. expense_category_id
 *   3. account_id
 *   4. nominal
 *   5. idempotency key
 *   6. path direktori barrier
 *   7. jumlah partisipan
 *   8. path file hasil (JSON)
 */

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\ExpenseService;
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

[$script, $userId, $categoryId, $accountId, $amount, $key, $barrierDir, $participants, $output] = $argv;

$actor = User::query()->findOrFail($userId);
$category = ExpenseCategory::query()->findOrFail($categoryId);
$account = Account::query()->findOrFail($accountId);

$slot = tempnam($barrierDir, 'p');
file_put_contents($slot, (string) getmypid());

$deadline = microtime(true) + 20;
while (count(glob($barrierDir.'/p*')) < (int) $participants && microtime(true) < $deadline) {
    usleep(5_000);
}

$result = ['outcome' => 'error', 'document_number' => null, 'error' => null];

try {
    $expense = $app->make(ExpenseService::class)->create(
        $actor,
        $category,
        $account,
        '2026-12-05',
        $amount,
        'Biaya uji concurrency',
        $key,
    );

    $result['outcome'] = 'posted';
    $result['document_number'] = $expense->document_number;
} catch (DomainException $e) {
    $result['outcome'] = 'rejected';
    $result['code'] = $e->errorCode;
    $result['error'] = $e->getMessage();
} catch (Throwable $e) {
    $result['error'] = get_class($e).': '.$e->getMessage();
}

file_put_contents($output, json_encode($result, JSON_UNESCAPED_UNICODE));

@unlink($slot);
