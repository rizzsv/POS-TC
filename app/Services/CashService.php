<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\CashMovement;
use App\Models\User;
use App\Services\Inventory\InventoryMath;
use Brick\Math\BigDecimal;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mutasi kas/bank (fondasi minimal FT-05).
 *
 * Keputusan Project Owner (2026-12-07):
 *
 * - Saldo awal dicatat sebagai mutasi **masuk** dengan
 *   `source_type = opening_balance` dan `source_id` null.
 * - Pembayaran pembelian dicatat sebagai mutasi **keluar** dengan
 *   `source_type = purchase` dan `source_id` = id dokumen pembelian.
 * - Saldo akun **diturunkan** dari ledger ini. Tidak ada kolom saldo di
 *   `accounts`, sehingga tidak ada dua sumber kebenaran yang bisa berselisih.
 *
 * Nominal disimpan positif; arah menentukan tandanya. Itu membuat penjumlahan
 * saldo dapat dilakukan dengan satu query tanpa menebak arti tanda.
 *
 * Tidak ada halaman biaya, transfer antar akun, rekonsiliasi, maupun
 * penyesuaian manual — semuanya di luar scope FT-05 dan FT-15.
 */
class CashService
{
    public const SOURCE_OPENING_BALANCE = 'opening_balance';

    public const SOURCE_PURCHASE = 'purchase';

    public const SOURCE_SALE = 'sale';

    public const SOURCE_EXPENSE = 'expense';

    /**
     * Mencatat pengeluaran biaya operasional (FT-15).
     *
     * `source_id` menunjuk dokumen biaya; unique index pada `cash_movements`
     * mencegah satu biaya mengurangi kas dua kali.
     *
     * Keputusan Owner: saldo akun **boleh** menjadi negatif. Tidak ada
     * pemeriksaan dana cukup di sini, konsisten dengan pembelian FT-05.
     */
    public function recordExpenseOutflow(
        User $actor,
        Account $account,
        string $expenseId,
        string $amount,
        string $occurredAt,
    ): CashMovement {
        if ($account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        return $this->record(
            $actor,
            $account,
            CashMovement::DIRECTION_OUTBOUND,
            self::SOURCE_EXPENSE,
            $expenseId,
            $amount,
            $occurredAt,
        );
    }

    /**
     * Mencatat penerimaan kas dari penjualan (FT-10).
     *
     * `source_id` menunjuk dokumen penjualan; unique index pada
     * `cash_movements` mencegah satu penjualan mencatat penerimaan dua kali.
     *
     * Untuk pembayaran tunai, nilai yang dicatat adalah **kas bersih**
     * (alokasi tunai), bukan uang yang diterima kasir: kembalian bukan
     * penerimaan, sehingga tidak boleh menambah saldo.
     */
    public function recordSaleInflow(
        User $actor,
        Account $account,
        string $saleId,
        string $amount,
        string $occurredAt,
    ): CashMovement {
        if ($account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        return $this->record(
            $actor,
            $account,
            CashMovement::DIRECTION_INBOUND,
            self::SOURCE_SALE,
            $saleId,
            $amount,
            $occurredAt,
        );
    }

    /**
     * Mencatat pembayaran pembelian sebagai kas keluar.
     *
     * Harus dipanggil di dalam transaksi pembelian agar kegagalan di tahap lain
     * ikut membatalkan mutasi ini.
     */
    public function recordPurchaseOutflow(
        User $actor,
        Account $account,
        string $purchaseDocumentId,
        string $amount,
        string $occurredAt,
    ): CashMovement {
        if ($account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        return $this->record(
            $actor,
            $account,
            CashMovement::DIRECTION_OUTBOUND,
            self::SOURCE_PURCHASE,
            $purchaseDocumentId,
            $amount,
            $occurredAt,
        );
    }

    /**
     * Mencatat saldo awal akun sebagai mutasi masuk.
     *
     * Mengikuti prinsip inisialisasi terkontrol Handbook: saldo awal disiapkan
     * sekali sebelum operasional, bukan penyesuaian manual rutin.
     */
    public function recordOpeningBalance(
        User $actor,
        Account $account,
        string $amount,
        string $occurredAt,
    ): CashMovement {
        if ($account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        return $this->record(
            $actor,
            $account,
            CashMovement::DIRECTION_INBOUND,
            self::SOURCE_OPENING_BALANCE,
            null,
            $amount,
            $occurredAt,
        );
    }

    /**
     * Saldo akun, dijumlahkan dari ledger sebagai decimal.
     *
     * Tidak memakai `sum()` SQL untuk hasil akhir karena penjumlahan `numeric`
     * di PostgreSQL sudah eksak, tetapi penjumlahan di PHP tetap harus lewat
     * BigDecimal agar tidak ada float yang menyentuh nilai uang.
     */
    public function balanceFor(User $actor, Account $account): BigDecimal
    {
        if ($account->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        return $this->balanceOf($account);
    }

    /**
     * Saldo akun tanpa pemeriksaan aktor; dipakai internal dan test.
     */
    public function balanceOf(Account $account): BigDecimal
    {
        $inbound = (string) CashMovement::query()
            ->where('account_id', $account->id)
            ->where('direction', CashMovement::DIRECTION_INBOUND)
            ->sum('amount');

        $outbound = (string) CashMovement::query()
            ->where('account_id', $account->id)
            ->where('direction', CashMovement::DIRECTION_OUTBOUND)
            ->sum('amount');

        return InventoryMath::value(
            InventoryMath::of($inbound)->minus(InventoryMath::of($outbound)),
        );
    }

    private function record(
        User $actor,
        Account $account,
        string $direction,
        string $sourceType,
        ?string $sourceId,
        string $amount,
        string $occurredAt,
    ): CashMovement {
        $value = InventoryMath::value($amount);

        if ($value->isLessThanOrEqualTo(0)) {
            throw new DomainException(
                'Nominal mutasi kas harus lebih besar dari nol.',
                'CASH_AMOUNT_INVALID',
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }

        return CashMovement::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $actor->business_id,
            'account_id' => $account->id,
            'direction' => $direction,
            'amount' => (string) $value,
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'occurred_at' => $occurredAt,
            'created_by' => $actor->id,
        ]);
    }
}
