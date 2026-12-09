<?php

namespace App\Services\Concerns;

use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Helper konsistensi transaksi FT-20:
 *
 * - Retry terbatas hanya untuk deadlock (SQLSTATE 40P01) dan serialization
 *   failure (SQLSTATE 40001) PostgreSQL.
 * - Tidak pernah melakukan nested retry ketika sudah berada di dalam transaksi
 *   luar (`DB::transactionLevel() > 0`): kegagalan dibiarkan naik agar seluruh
 *   transaksi diulang dari awal.
 * - Tidak pernah me-retry DomainException, error validasi, maupun error bisnis.
 */
trait RetriesDeadlocks
{
    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    protected function withDeadlockRetry(callable $callback, int $maxAttempts = 3): mixed
    {
        // Di dalam transaksi luar (savepoint), deadlock membatalkan seluruh
        // transaksi PostgreSQL (25P02). Biarkan error naik ke batas terluar.
        if (DB::transactionLevel() > 0) {
            return $callback();
        }

        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $e) {
                if (! $this->isDeadlockOrSerializationFailure($e) || $attempt >= $maxAttempts) {
                    throw $e;
                }

                usleep(20_000 * $attempt);
            }
        }
    }

    protected function isDeadlockOrSerializationFailure(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        if ($sqlState === '40P01' || $sqlState === '40001') {
            return true;
        }

        $code = (string) $e->getCode();

        if ($code === '40P01' || $code === '40001') {
            return true;
        }

        // Fallback pesan sebagai pelengkap apabila driver tidak mengisi SQLSTATE.
        $message = $e->getMessage();

        return str_contains($message, 'deadlock detected')
            || str_contains($message, 'could not serialize access');
    }

    /**
     * Memastikan pelanggaran unique berasal dari constraint idempotency yang
     * dimaksud, bukan pelanggaran unique constraint lain (mis. nomor dokumen).
     */
    protected function isIdempotencyConstraintViolation(
        UniqueConstraintViolationException $e,
        string $constraintName,
    ): bool {
        $message = $e->getMessage();

        if (str_contains($message, $constraintName)) {
            return true;
        }

        // SQLite in-memory menyebut nama kolom, bukan nama constraint.
        return str_contains($message, 'idempotency_key');
    }
}
