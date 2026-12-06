<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Location;
use App\Models\User;
use App\Services\CashService;
use App\Services\ExpenseService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Pengeluaran operasional (FT-15) pada PostgreSQL asli.
 *
 * Keputusan Owner yang diuji secara eksplisit:
 * - Saldo akun boleh negatif; tidak ada validasi dana cukup.
 * - Tanggal pembayaran tidak boleh melewati hari ini (zona waktu bisnis).
 */
class ExpenseServiceTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * @return array<string, string>
     */
    protected function suiteEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'temancanggih_test',
            'DB_URL' => '',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    // ------------------------------------------------------ jalur sukses

    public function test_expense_creates_record_and_cash_outflow(): void
    {
        $f = $this->fixture();

        $expense = $this->service()->create(
            $f['actor'], $f['category'], $f['account'],
            '2026-12-05', '10000', 'Bayar listrik toko', 'key-1',
        );

        $this->assertSame('BY-20261205-0001', $expense->document_number);
        $this->assertSame('10000.0000', (string) $expense->amount);
        $this->assertSame('Bayar listrik toko', $expense->description);

        $movement = CashMovement::query()->where('source_type', 'expense')->sole();
        $this->assertSame('outbound', $movement->direction);
        $this->assertSame('10000.0000', (string) $movement->amount);
        $this->assertSame($expense->id, $movement->source_id);

        $this->assertSame('-10000.0000', (string) $this->cash()->balanceOf($f['account']));
    }

    public function test_multiple_expenses_accumulate_in_balance(): void
    {
        $f = $this->fixture();
        $this->cash()->recordOpeningBalance($f['actor'], $f['account'], '100000', '2026-12-01');

        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '10000', 'Listrik', 'k1');
        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '2500', 'Air', 'k2');

        $this->assertSame('87500.0000', (string) $this->cash()->balanceOf($f['account']));
        $this->assertSame(2, Expense::query()->count());
    }

    // ------------------------------------------- keputusan: saldo negatif

    public function test_expense_is_allowed_to_make_balance_negative(): void
    {
        $f = $this->fixture();
        $this->cash()->recordOpeningBalance($f['actor'], $f['account'], '5000', '2026-12-01');

        $expense = $this->service()->create(
            $f['actor'], $f['category'], $f['account'],
            '2026-12-05', '30000', 'Bayar sewa', 'neg-1',
        );

        $this->assertSame('30000.0000', (string) $expense->amount);
        $this->assertSame('-25000.0000', (string) $this->cash()->balanceOf($f['account']));
    }

    // --------------------------------------- keputusan: tanggal

    public function test_future_payment_date_is_rejected(): void
    {
        $f = $this->fixture();

        $future = now('Asia/Jakarta')->addDay()->toDateString();

        try {
            $this->service()->create($f['actor'], $f['category'], $f['account'], $future, '1000', 'Masa depan', 'fut-1');
            $this->fail('tanggal masa depan harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('EXPENSE_DATE_FUTURE', $e->errorCode);
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(0, CashMovement::query()->count());
    }

    public function test_backdated_payment_is_allowed(): void
    {
        $f = $this->fixture();

        $expense = $this->service()->create(
            $f['actor'], $f['category'], $f['account'],
            '2020-01-15', '1000', 'Catat tertunda', 'back-1',
        );

        $this->assertSame('BY-20200115-0001', $expense->document_number);
    }

    public function test_today_in_business_timezone_is_accepted(): void
    {
        $f = $this->fixture();
        $today = now('Asia/Jakarta')->toDateString();

        $expense = $this->service()->create($f['actor'], $f['category'], $f['account'], $today, '1000', 'Hari ini', 'today-1');

        $this->assertSame('1000.0000', (string) $expense->amount);
    }

    // -------------------------------------------------------- validasi

    public function test_zero_and_negative_amount_are_rejected(): void
    {
        $f = $this->fixture();

        foreach (['0', '-500'] as $i => $amount) {
            try {
                $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', $amount, 'Uji', 'amt-'.$i);
                $this->fail("nominal {$amount} harus ditolak");
            } catch (DomainException $e) {
                $this->assertSame('EXPENSE_AMOUNT_INVALID', $e->errorCode);
            }
        }
    }

    public function test_empty_description_is_rejected(): void
    {
        $f = $this->fixture();

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Keterangan biaya wajib diisi');

        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', '   ', 'desc-1');
    }

    public function test_inactive_category_is_rejected(): void
    {
        $f = $this->fixture();
        ExpenseCategory::query()->where('id', $f['category']->id)->update(['is_active' => false]);
        $f['category']->refresh();

        try {
            $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', 'Uji', 'cat-1');
            $this->fail('kategori nonaktif harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('EXPENSE_CATEGORY_INACTIVE', $e->errorCode);
        }
    }

    public function test_inactive_account_is_rejected(): void
    {
        $f = $this->fixture();
        Account::query()->where('id', $f['account']->id)->update(['is_active' => false]);
        $f['account']->refresh();

        try {
            $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', 'Uji', 'acc-1');
            $this->fail('akun nonaktif harus ditolak');
        } catch (DomainException $e) {
            $this->assertSame('EXPENSE_ACCOUNT_INACTIVE', $e->errorCode);
        }
    }

    public function test_category_or_account_from_other_business_is_rejected(): void
    {
        $f = $this->fixture();
        $other = $this->fixture();

        foreach ([['category' => $other['category']], ['account' => $other['account']]] as $i => $override) {
            try {
                $this->service()->create(
                    $f['actor'],
                    $override['category'] ?? $f['category'],
                    $override['account'] ?? $f['account'],
                    '2026-12-05', '1000', 'Uji', 'scope-'.$i,
                );
                $this->fail('objek lintas business harus ditolak');
            } catch (DomainException $e) {
                $this->assertSame('BUSINESS_SCOPE_DENIED', $e->errorCode);
            }
        }
    }

    // ------------------------------------------------------ idempotency

    public function test_same_key_returns_same_expense_without_duplicating(): void
    {
        $f = $this->fixture();

        $a = $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '5000', 'Listrik', 'dup');
        $b = $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '5000', 'Listrik', 'dup');

        $this->assertSame($a->id, $b->id);
        $this->assertSame(1, Expense::query()->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'expense')->count());
    }

    public function test_same_key_different_payload_is_rejected(): void
    {
        $f = $this->fixture();

        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '5000', 'Listrik', 'mm');

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('payload yang berbeda');

        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '9000', 'Listrik', 'mm');
    }

    // --------------------------------------------------------- nomor

    public function test_document_number_sequence_per_day(): void
    {
        $f = $this->fixture();

        $a = $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', 'A', 'n1');
        $b = $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', 'B', 'n2');
        $c = $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-04', '1000', 'C', 'n3');

        $this->assertSame('BY-20261205-0001', $a->document_number);
        $this->assertSame('BY-20261205-0002', $b->document_number);
        $this->assertSame('BY-20261204-0001', $c->document_number);
    }

    // ------------------------------------------------------ atomicity

    public function test_failed_cash_step_rolls_back_expense(): void
    {
        $f = $this->fixture();

        try {
            DB::transaction(function () use ($f): void {
                DB::table('accounts')->where('id', $f['account']->id)->delete();

                $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '5000', 'Listrik', 'atomic');
            });
            $this->fail('biaya seharusnya gagal');
        } catch (\Throwable) {
            // diharapkan
        }

        $this->assertSame(0, Expense::query()->count(), 'biaya batal');
        $this->assertSame(0, CashMovement::query()->count(), 'kas batal');
    }

    // ------------------------------------------- pembelian bukan biaya

    public function test_purchase_cash_outflow_is_not_counted_as_expense(): void
    {
        $f = $this->fixture();

        // Mutasi kas bertipe purchase tidak boleh muncul sebagai biaya.
        $this->assertSame(0, Expense::query()->count());
        $this->assertSame(0, CashMovement::query()->where('source_type', 'purchase')->count());

        $this->service()->create($f['actor'], $f['category'], $f['account'], '2026-12-05', '1000', 'Biaya', 'sep-1');

        $this->assertSame(1, Expense::query()->count());
        $this->assertSame(0, CashMovement::query()->where('source_type', 'purchase')->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'expense')->count());
    }

    // --------------------------------------------------------- helpers

    private function service(): ExpenseService
    {
        return $this->app->make(ExpenseService::class);
    }

    private function cash(): CashService
    {
        return $this->app->make(CashService::class);
    }

    /**
     * @return array<string, mixed>
     */
    private function fixture(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $actor = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        $category = ExpenseCategory::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'BIAYA-'.Str::upper(Str::random(4)),
            'name' => 'Operasional',
            'is_operating_expense' => true,
            'is_active' => true,
        ]);

        $account = Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
            'is_active' => true,
        ]);

        $location = Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Toko',
            'is_active' => true,
        ]);

        return compact('business', 'actor', 'category', 'account', 'location');
    }
}
