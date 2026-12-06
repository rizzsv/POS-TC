<?php

/**
 * Worker deaktivasi Owner untuk test concurrency.
 *
 * Dijalankan sebagai proses PHP terpisah sehingga memiliki koneksi database
 * sendiri. Sinkronisasi dengan proses lain memakai file barrier sehingga kedua
 * transaksi benar-benar overlap, bukan berjalan bergantian.
 *
 * Argumen:
 *   1. user_id yang akan dinonaktifkan
 *   2. path file barrier (touch untuk menandai siap, tunggu semua siap)
 *   3. jumlah partisipan
 *   4. path file hasil (JSON)
 *
 * Keluaran: menulis hasil ke file, exit 0 bila berhasil/blokir, 1 bila error.
 */

use App\Exceptions\DomainException;
use App\Models\User;
use App\Services\OwnerGuard;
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

// Pastikan koneksi benar-benar mengarah ke database test. `.env` memuat
// database development, sehingga config harus ditimpa setelah bootstrap.
config([
    'database.default' => 'pgsql',
    'database.connections.pgsql.database' => 'temancanggih_test',
    'database.connections.pgsql.url' => null,
]);
DB::purge('pgsql');

[$script, $userId, $barrierDir, $participants, $resultFile] = $argv;

$participants = (int) $participants;

$write = function (array $payload) use ($resultFile): void {
    file_put_contents($resultFile, json_encode($payload));
};

try {
    // Fase 1: tandai siap.
    touch($barrierDir.'/ready-'.getmypid());

    // Fase 2: tunggu seluruh partisipan siap sebelum menyentuh data.
    $deadline = microtime(true) + 10.0;
    while (microtime(true) < $deadline) {
        $ready = count(glob($barrierDir.'/ready-*'));
        if ($ready >= $participants) {
            break;
        }
        usleep(1000);
    }

    $startedAt = microtime(true);

    // Fase 3: transaksi nyata dengan row lock pada business.
    DB::transaction(function () use ($userId, &$outcome): void {
        $user = User::query()->whereKey($userId)->lockForUpdate()->firstOrFail();

        $guard = app(OwnerGuard::class);
        $guard->assertOwnerRemainsAfterRemoval($user);

        // Beri kesempatan transaksi lain mencapai titik lock yang sama,
        // meniru pengerjaan yang tidak instan di dalam transaksi.
        usleep(150_000);

        $user->forceFill(['is_active' => false])->save();

        $outcome = 'deactivated';
    });

    $write([
        'outcome' => $outcome ?? 'unknown',
        'started_at' => $startedAt,
        'finished_at' => microtime(true),
        'pid' => getmypid(),
    ]);

    exit(0);
} catch (DomainException $e) {
    $write([
        'outcome' => 'blocked',
        'code' => $e->errorCode,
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
