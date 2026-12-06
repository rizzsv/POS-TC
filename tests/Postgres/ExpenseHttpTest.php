<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use App\Services\CashService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Endpoint HTTP biaya (FT-15).
 *
 * Membuktikan otorisasi `expenses.manage`, business scope, validasi tanggal dan
 * nominal, idempotency, serta saldo yang ditampilkan dari ledger.
 */
class ExpenseHttpTest extends TestCase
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

    // ------------------------------------------------------ otorisasi

    public function test_guest_is_redirected_from_expenses(): void
    {
        $this->get('/expenses')->assertRedirect('/login');
        $this->post('/expenses', [])->assertRedirect('/login');
    }

    public function test_user_without_expenses_manage_is_forbidden(): void
    {
        $actor = $this->fixture(['sales.manage', 'purchases.manage']);

        $this->asActor($actor)->get('/expenses')->assertForbidden();
        $this->asActor($actor)->post('/expenses', [])->assertForbidden();

        $this->assertSame(0, Expense::query()->count());
    }

    public function test_actor_with_expenses_manage_can_open_page(): void
    {
        $this->asActor($this->fixture(['expenses.manage']))->get('/expenses')->assertOk();
    }

    // ------------------------------------------------------ jalur sukses

    public function test_expense_is_stored_with_cash_outflow(): void
    {
        $actor = $this->fixture(['expenses.manage']);

        $this->asActor($actor)->post('/expenses', $this->payload($actor))->assertRedirect('/expenses');

        $expense = Expense::query()->sole();

        $this->assertSame('BY-20261205-0001', $expense->document_number);
        $this->assertSame('10000.0000', (string) $expense->amount);
        $this->assertSame(1, CashMovement::query()->where('source_type', 'expense')->count());

        $account = Account::query()->where('business_id', $actor->business_id)->sole();
        $this->assertSame('-10000.0000', (string) $this->app->make(CashService::class)->balanceOf($account));
    }

    public function test_repeated_request_with_same_key_does_not_duplicate(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $payload = $this->payload($actor, ['idempotency_key' => 'dup-key']);

        $this->asActor($actor)->post('/expenses', $payload);
        $this->asActor($actor)->post('/expenses', $payload);

        $this->assertSame(1, Expense::query()->count());
        $this->assertSame(1, CashMovement::query()->where('source_type', 'expense')->count());
    }

    // ------------------------------------------------------- validasi

    public function test_required_fields_are_validated(): void
    {
        $actor = $this->fixture(['expenses.manage']);

        $this->asActor($actor)
            ->post('/expenses', [])
            ->assertSessionHasErrors(['expense_category_id', 'account_id', 'paid_at', 'amount', 'description', 'idempotency_key']);
    }

    public function test_future_payment_date_is_rejected_by_validation(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $future = now('Asia/Jakarta')->addDay()->toDateString();

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['paid_at' => $future]))
            ->assertSessionHasErrors('paid_at');

        $this->assertSame(0, Expense::query()->count());
    }

    public function test_backdated_payment_is_accepted(): void
    {
        $actor = $this->fixture(['expenses.manage']);

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['paid_at' => '2020-03-01']))
            ->assertRedirect('/expenses');

        $this->assertSame('BY-20200301-0001', Expense::query()->sole()->document_number);
    }

    public function test_zero_amount_is_rejected(): void
    {
        $actor = $this->fixture(['expenses.manage']);

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['amount' => '0']))
            ->assertSessionHasErrors('amount');
    }

    public function test_excess_decimals_are_rejected(): void
    {
        $actor = $this->fixture(['expenses.manage']);

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['amount' => '100.12345']))
            ->assertSessionHasErrors('amount');
    }

    public function test_foreign_category_or_account_is_rejected(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $other = $this->fixture(['expenses.manage']);

        $foreignCategory = ExpenseCategory::query()->where('business_id', $other->business_id)->sole();
        $foreignAccount = Account::query()->where('business_id', $other->business_id)->sole();

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['expense_category_id' => $foreignCategory->id]))
            ->assertSessionHasErrors('expense_category_id');

        $this->asActor($actor)
            ->post('/expenses', $this->payload($actor, ['account_id' => $foreignAccount->id]))
            ->assertSessionHasErrors('account_id');

        $this->assertSame(0, Expense::query()->count());
    }

    // -------------------------------------------- saldo dari ledger

    public function test_page_shows_balance_derived_from_ledger_including_negative(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $account = Account::query()->where('business_id', $actor->business_id)->sole();

        $cash = $this->app->make(CashService::class);
        $cash->recordOpeningBalance($actor, $account, '5000', '2026-12-01');
        $cash->recordExpenseOutflow($actor, $account, (string) Str::orderedUuid(), '8000', '2026-12-05');

        $this->asActor($actor)
            ->get('/expenses')
            ->assertInertia(fn ($page) => $page
                ->component('expenses/Index')
                ->where('accounts.0.balance', '-3000.0000'));
    }

    public function test_detail_page_shows_expense(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $this->asActor($actor)->post('/expenses', $this->payload($actor));
        $expense = Expense::query()->sole();

        $this->asActor($actor)
            ->get('/expenses/'.$expense->id)
            ->assertInertia(fn ($page) => $page
                ->component('expenses/Show')
                ->where('expense.document_number', $expense->document_number)
                ->where('expense.amount', '10000.0000'));
    }

    public function test_foreign_expense_detail_returns_404(): void
    {
        $actor = $this->fixture(['expenses.manage']);
        $this->asActor($actor)->post('/expenses', $this->payload($actor));
        $expense = Expense::query()->sole();

        $other = $this->fixture(['expenses.manage']);

        $this->asActor($other)->get('/expenses/'.$expense->id)->assertNotFound();
    }

    // --------------------------------------------------------- helpers

    private function asActor(User $user): static
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(User $actor, array $overrides = []): array
    {
        $category = ExpenseCategory::query()->where('business_id', $actor->business_id)->sole();
        $account = Account::query()->where('business_id', $actor->business_id)->sole();

        return array_merge([
            'expense_category_id' => $category->id,
            'account_id' => $account->id,
            'paid_at' => '2026-12-05',
            'amount' => '10000',
            'description' => 'Bayar listrik',
            'idempotency_key' => 'http-'.Str::random(8),
        ], $overrides);
    }

    /**
     * @param  array<int, string>  $codes
     */
    private function fixture(array $codes): User
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Role '.Str::random(4),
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

        DB::table('user_roles')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $actor->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);

        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                ['id' => (string) Str::orderedUuid(), 'module' => Str::before($code, '.'), 'description' => $code],
            );

            DB::table('role_permissions')->insert([
                'id' => (string) Str::orderedUuid(),
                'role_id' => $role->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        ExpenseCategory::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'BIAYA-'.Str::upper(Str::random(4)),
            'name' => 'Operasional',
            'is_operating_expense' => true,
            'is_active' => true,
        ]);

        Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'ACC-'.Str::upper(Str::random(4)),
            'name' => 'Kas',
            'account_type' => 'cash',
            'is_active' => true,
        ]);

        return $actor;
    }
}
