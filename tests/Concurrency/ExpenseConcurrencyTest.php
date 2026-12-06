<?php

namespace Tests\Concurrency;

use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CashService;
use App\Services\Inventory\InventoryMath;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Concurrency biaya FT-15 pada PostgreSQL asli.
 *
 * Setiap skenario dijalankan 20 kali dengan proses terpisah dan barrier
 * berkas, sehingga transaksi benar-benar bersamaan.
 */
class ExpenseConcurrencyTest extends TestCase
{
    use DatabaseTruncation;

    private const REPEATS = 20;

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

    /**
     * Idempotency key sama secara bersamaan: tepat satu biaya dan satu mutasi.
     */
    public function test_same_idempotency_key_concurrently_twenty_times(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());

        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();
            $key = 'same-'.$attempt;

            $dir = sys_get_temp_dir().'/exp-key-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '10000', $key, $dir, 2, 1),
                $this->spawn($f, '10000', $key, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $expenses = Expense::query()->where('business_id', $f['business']->id)->count();
            $cash = CashMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('source_type', 'expense')
                ->count();

            if ($expenses !== 1 || $cash !== 1) {
                $failures[] = compact('attempt', 'expenses', 'cash');
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Nomor dokumen berbeda-beda saat dicatat bersamaan.
     */
    public function test_concurrent_document_numbers_are_unique_twenty_times(): void
    {
        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            $dir = sys_get_temp_dir().'/exp-num-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '1000', 'num-a-'.$attempt, $dir, 3, 1),
                $this->spawn($f, '1000', 'num-b-'.$attempt, $dir, 3, 2),
                $this->spawn($f, '1000', 'num-c-'.$attempt, $dir, 3, 3),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $numbers = Expense::query()
                ->where('business_id', $f['business']->id)
                ->pluck('document_number')
                ->all();

            if (count($numbers) !== 3 || count(array_unique($numbers)) !== 3) {
                $failures[] = ['attempt' => $attempt, 'numbers' => $numbers];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    /**
     * Setelah pencatatan bersamaan: jumlah kas keluar = jumlah biaya, dan
     * saldo akun = negatif dari total biaya.
     */
    public function test_ledger_stays_consistent_twenty_times(): void
    {
        $failures = [];

        for ($attempt = 1; $attempt <= self::REPEATS; $attempt++) {
            $f = $this->fixture();

            $dir = sys_get_temp_dir().'/exp-cons-'.Str::random(8);
            mkdir($dir, 0777, true);

            $handles = [
                $this->spawn($f, '3000', 'cons-a-'.$attempt, $dir, 2, 1),
                $this->spawn($f, '4000', 'cons-b-'.$attempt, $dir, 2, 2),
            ];

            array_map(fn ($h) => $this->waitFor($h), $handles);

            $expenseTotal = InventoryMath::value(Expense::query()
                ->where('business_id', $f['business']->id)
                ->sum('amount') ?: '0');

            $cashOut = InventoryMath::value(CashMovement::query()
                ->where('business_id', $f['business']->id)
                ->where('source_type', 'expense')
                ->sum('amount') ?: '0');

            $balance = $this->app->make(CashService::class)->balanceOf($f['account']);

            $ok = (string) $expenseTotal === (string) $cashOut
                && (string) InventoryMath::value($balance->plus($cashOut)) === '0.0000'
                && Expense::query()->count() === CashMovement::query()->where('source_type', 'expense')->count();

            if (! $ok) {
                $failures[] = [
                    'attempt' => $attempt,
                    'expense_total' => (string) $expenseTotal,
                    'cash_out' => (string) $cashOut,
                    'balance' => (string) $balance,
                ];
            }

            array_map('unlink', glob($dir.'/*') ?: []);
            @rmdir($dir);
        }

        $this->assertSame([], $failures, 'Percobaan gagal: '.json_encode($failures, JSON_PRETTY_PRINT));
    }

    // --------------------------------------------------------- helpers

    /**
     * @param  array<string, mixed>  $f
     * @return array{0: resource, 1: array<int, resource>}
     */
    private function spawn(array $f, string $amount, string $key, string $dir, int $participants, int $slot): array
    {
        $worker = __DIR__.'/workers/expense_worker.php';

        $command = sprintf(
            'php %s %s %s %s %s %s %s %d %s 2>&1',
            escapeshellarg($worker),
            escapeshellarg($f['actor']->id),
            escapeshellarg($f['category']->id),
            escapeshellarg($f['account']->id),
            escapeshellarg($amount),
            escapeshellarg($key),
            escapeshellarg($dir),
            $participants,
            escapeshellarg($dir.'/result-'.$slot.'.json'),
        );

        $process = proc_open($command, [
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ], $pipes);

        return [$process, $pipes];
    }

    /**
     * @param  array{0: resource, 1: array<int, resource>}  $handle
     */
    private function waitFor(array $handle): void
    {
        [$process, $pipes] = $handle;

        foreach ($pipes as $pipe) {
            stream_get_contents($pipe);
            fclose($pipe);
        }

        proc_close($process);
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

        return compact('business', 'actor', 'category', 'account');
    }
}
