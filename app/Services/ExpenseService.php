<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use Brick\Math\BigDecimal;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pencatatan biaya operasional yang sudah dibayar (FT-15).
 *
 * Handbook v2.0 §8: satu biaya menghasilkan satu catatan biaya dan satu kas
 * keluar, keduanya atomik. Tidak ada biaya belum dibayar, utang biaya,
 * approval, maupun modul transfer.
 *
 * Keputusan Project Owner (2026-12-09):
 *
 * - **Saldo boleh negatif.** Tidak ada validasi dana cukup, konsisten dengan
 *   pembelian FT-05. Saldo akun tetap diturunkan dari ledger, bukan kolom.
 * - **Tanggal pembayaran tidak boleh melewati hari ini.** Backdate diizinkan.
 *   Perbandingan memakai zona waktu bisnis, bukan UTC, agar "hari ini"
 *   berarti hari kerja pengguna.
 */
class ExpenseService
{
    public const DEADLOCK_ATTEMPTS = 3;

    public function __construct(private readonly CashService $cash) {}

    public function create(
        User $actor,
        ExpenseCategory $category,
        Account $account,
        string $paidAt,
        string $amount,
        string $description,
        string $idempotencyKey,
    ): Expense {
        if ($category->business_id !== $actor->business_id || $account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        if (! $category->is_active) {
            throw new DomainException(
                'Kategori biaya tidak aktif.',
                'EXPENSE_CATEGORY_INACTIVE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        if (! $account->is_active) {
            throw new DomainException(
                'Akun kas/bank tidak aktif.',
                'EXPENSE_ACCOUNT_INACTIVE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $value = InventoryMath::value($amount);

        if ($value->isLessThanOrEqualTo(0)) {
            throw new DomainException(
                'Nominal biaya harus lebih besar dari nol.',
                'EXPENSE_AMOUNT_INVALID',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $this->assertNotFuture($actor, $paidAt);

        $trimmed = trim($description);

        if ($trimmed === '') {
            throw new DomainException(
                'Keterangan biaya wajib diisi.',
                'EXPENSE_DESCRIPTION_REQUIRED',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        $payloadHash = hash('sha256', (string) json_encode([
            'business_id' => $actor->business_id,
            'expense_category_id' => $category->id,
            'account_id' => $account->id,
            'paid_at' => $paidAt,
            'amount' => (string) $value,
            'description' => $trimmed,
        ]));

        return $this->withDeadlockRetry(function () use (
            $actor, $category, $account, $paidAt, $value, $trimmed, $idempotencyKey, $payloadHash
        ): Expense {
            try {
                return DB::transaction(function () use (
                    $actor, $category, $account, $paidAt, $value, $trimmed, $idempotencyKey, $payloadHash
                ): Expense {
                    $expense = Expense::query()->create([
                        'id' => (string) Str::orderedUuid(),
                        'business_id' => $actor->business_id,
                        'expense_category_id' => $category->id,
                        'account_id' => $account->id,
                        'document_number' => $this->nextDocumentNumber($actor, $paidAt),
                        'paid_at' => $paidAt,
                        'amount' => (string) $value,
                        'description' => $trimmed,
                        'status' => Expense::STATUS_POSTED,
                        'idempotency_key' => $idempotencyKey,
                        'payload_hash' => $payloadHash,
                        'created_by' => $actor->id,
                    ]);

                    // Kas keluar di transaksi yang sama: gagal di sini
                    // membatalkan biayanya.
                    $this->cash->recordExpenseOutflow(
                        $actor,
                        $account,
                        (string) $expense->getKey(),
                        (string) $value,
                        $paidAt,
                    );

                    return $expense;
                });
            } catch (UniqueConstraintViolationException) {
                $existing = $this->existingByIdempotency($actor, $idempotencyKey, $payloadHash);

                if ($existing === null) {
                    throw new DomainException(
                        'Biaya dengan kunci ini sedang diproses. Ulangi permintaan.',
                        'EXPENSE_IN_PROGRESS',
                        Response::HTTP_CONFLICT,
                    );
                }

                return $existing;
            }
        });
    }

    public function existingByIdempotency(User $actor, string $idempotencyKey, ?string $payloadHash = null): ?Expense
    {
        $expense = Expense::query()
            ->where('business_id', $actor->business_id)
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($expense === null) {
            return null;
        }

        if ($payloadHash !== null && $expense->payload_hash !== $payloadHash) {
            throw new DomainException(
                'Kunci idempotency sudah dipakai untuk payload yang berbeda.',
                'EXPENSE_IDEMPOTENCY_MISMATCH',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return $expense;
    }

    /**
     * Nomor berikutnya: BY-YYYYMMDD-NNNN, urutan per business per tanggal.
     */
    public function nextDocumentNumber(User $actor, string $date): string
    {
        $identity = ['business_id' => $actor->business_id, 'sequence_date' => $date];

        if (! DB::table('expense_number_sequences')->where($identity)->exists()) {
            try {
                DB::transaction(function () use ($identity): void {
                    DB::table('expense_number_sequences')->insert([
                        'id' => (string) Str::orderedUuid(),
                        ...$identity,
                        'last_number' => 0,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                });
            } catch (UniqueConstraintViolationException) {
                // Proses lain membuat counter yang sama; lanjut ke penguncian.
            }
        }

        /** @var object $row */
        $row = DB::table('expense_number_sequences')->where($identity)->lockForUpdate()->first();

        $next = (int) $row->last_number + 1;

        DB::table('expense_number_sequences')
            ->where('id', $row->id)
            ->update(['last_number' => $next, 'updated_at' => now()]);

        return sprintf('BY-%s-%04d', str_replace('-', '', $date), $next);
    }

    /**
     * Menolak tanggal pembayaran di masa depan.
     *
     * Dibandingkan dalam zona waktu business aktor (default `Asia/Jakarta`
     * pada skema), bukan UTC dan bukan `app.timezone`: "hari ini" bagi
     * pengguna adalah hari kerja lokasinya. Backdate tidak dibatasi.
     */
    private function assertNotFuture(User $actor, string $paidAt): void
    {
        $timezone = $actor->business?->timezone ?: 'Asia/Jakarta';
        $today = now($timezone)->toDateString();

        if ($paidAt > $today) {
            throw new DomainException(
                'Tanggal pembayaran tidak boleh melewati hari ini.',
                'EXPENSE_DATE_FUTURE',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function withDeadlockRetry(callable $callback): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $callback();
            } catch (QueryException $e) {
                $message = $e->getMessage();
                $isDeadlock = str_contains($message, 'deadlock detected')
                    || str_contains($message, 'could not serialize access');

                if (! $isDeadlock || $attempt >= self::DEADLOCK_ATTEMPTS) {
                    throw $e;
                }

                usleep(20_000 * $attempt);
            }
        }
    }

    /**
     * Saldo akun, diturunkan dari ledger `cash_movements`.
     */
    public function accountBalance(Account $account): BigDecimal
    {
        return $this->cash->balanceOf($account);
    }
}
