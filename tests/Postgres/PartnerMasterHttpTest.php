<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Account;
use App\Models\Business;
use App\Models\ExpenseCategory;
use App\Models\PaymentMethod;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Supplier;
use App\Models\User;
use Database\Seeders\PartnerPermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Master data FT-03: pemasok, akun kas/bank, kategori biaya, metode bayar.
 *
 * Membuktikan authorization backend, business scope, unique code per
 * business, dan pemetaan domain error ke respons HTTP yang benar.
 */
class PartnerMasterHttpTest extends TestCase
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

    // ------------------------------------------------------------ permission

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function masterEndpoints(): array
    {
        return [
            'suppliers' => ['/suppliers', 'suppliers.manage'],
            'accounts' => ['/accounts', 'accounts.manage'],
            'expense-categories' => ['/expense-categories', 'expense_categories.manage'],
            'payment-methods' => ['/payment-methods', 'payment_methods.manage'],
        ];
    }

    #[DataProvider('masterEndpoints')]
    public function test_guest_is_redirected_to_login(string $path, string $permission): void
    {
        $this->get($path)->assertRedirect('/login');
    }

    #[DataProvider('masterEndpoints')]
    public function test_user_without_permission_is_forbidden(string $path, string $permission): void
    {
        [$business, $user] = $this->userWithPermissions(['products.view']);

        $this->asActor($user)->get($path)->assertForbidden();
    }

    #[DataProvider('masterEndpoints')]
    public function test_owner_can_open_master_page(string $path, string $permission): void
    {
        [$business, $user] = $this->userWithPermissions(['suppliers.manage', 'accounts.manage', 'expense_categories.manage', 'payment_methods.manage']);

        $this->asActor($user)->get($path)->assertOk();
    }

    /**
     * Regresi: tanpa middleware pada route, endpoint mutasi akan memproses
     * permintaan dari pengguna tanpa permission.
     */
    #[DataProvider('masterEndpoints')]
    public function test_store_without_permission_is_forbidden(string $path, string $permission): void
    {
        [$business, $user] = $this->userWithPermissions(['products.view']);

        $this->asActor($user)
            ->post($path, ['code' => 'X-1', 'name' => 'Uji'])
            ->assertForbidden();
    }

    // ------------------------------------------------------------- supplier

    public function test_supplier_can_be_created_and_listed(): void
    {
        [$business, $user] = $this->userWithPermissions(['suppliers.manage']);

        $this->asActor($user)->post('/suppliers', [
            'code' => 'SUP-01',
            'name' => 'CV Sumber Rejeki',
            'phone' => '0812000111',
            'email' => 'sumber@example.test',
            'default_due_days' => 14,
        ])->assertRedirect('/suppliers');

        $row = Supplier::query()->where('code', 'SUP-01')->firstOrFail();

        $this->assertSame($business->id, $row->business_id, 'business_id harus dari aktor, bukan request');
        $this->assertSame(14, $row->default_due_days);

        $this->asActor($user)->get('/suppliers')->assertOk();
    }

    public function test_business_id_from_request_is_ignored(): void
    {
        [$business, $user] = $this->userWithPermissions(['suppliers.manage']);
        $other = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business Lain',
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $this->asActor($user)->post('/suppliers', [
            'code' => 'SUP-02',
            'name' => 'Pemasok Uji',
            'business_id' => $other->id,
        ])->assertRedirect('/suppliers');

        $row = Supplier::query()->where('code', 'SUP-02')->firstOrFail();

        $this->assertSame($business->id, $row->business_id);
        $this->assertNotSame($other->id, $row->business_id);
    }

    public function test_duplicate_supplier_code_is_rejected_with_field_error(): void
    {
        [$business, $user] = $this->userWithPermissions(['suppliers.manage']);

        $payload = ['code' => 'SUP-03', 'name' => 'Pemasok A'];

        $this->asActor($user)->post('/suppliers', $payload)->assertRedirect('/suppliers');
        $this->asActor($user)
            ->post('/suppliers', $payload)
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Supplier::query()->where('code', 'SUP-03')->count());
    }

    public function test_same_supplier_code_allowed_in_different_business(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['suppliers.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['suppliers.manage']);

        $payload = ['code' => 'SUP-BERSAMA', 'name' => 'Pemasok Lintas'];

        $this->asActor($userA)->post('/suppliers', $payload)->assertRedirect('/suppliers');
        $this->asActor($userB)->post('/suppliers', $payload)->assertRedirect('/suppliers');

        $this->assertSame(1, Supplier::query()->where('business_id', $businessA->id)->count());
        $this->assertSame(1, Supplier::query()->where('business_id', $businessB->id)->count());
    }

    public function test_supplier_from_other_business_cannot_be_updated(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['suppliers.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['suppliers.manage']);

        $foreign = $this->supplier($businessB, 'SUP-ASING');

        $this->asActor($userA)
            ->put("/suppliers/{$foreign->id}", ['name' => 'Diubah'])
            ->assertNotFound();

        $this->assertSame('Pemasok', $foreign->fresh()->name);
    }

    public function test_supplier_from_other_business_cannot_be_deleted(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['suppliers.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['suppliers.manage']);

        $foreign = $this->supplier($businessB, 'SUP-ASING2');

        $this->asActor($userA)
            ->delete("/suppliers/{$foreign->id}")
            ->assertNotFound();

        $this->assertNull($foreign->fresh()->deleted_at);
    }

    public function test_supplier_update_and_soft_delete(): void
    {
        [$business, $user] = $this->userWithPermissions(['suppliers.manage']);
        $supplier = $this->supplier($business, 'SUP-05');

        $this->asActor($user)
            ->put("/suppliers/{$supplier->id}", ['name' => 'Nama Baru', 'is_active' => false])
            ->assertRedirect('/suppliers');

        $supplier->refresh();
        $this->assertSame('Nama Baru', $supplier->name);
        $this->assertFalse($supplier->is_active);

        $this->asActor($user)
            ->delete("/suppliers/{$supplier->id}")
            ->assertRedirect('/suppliers');

        $this->assertSoftDeleted('suppliers', ['id' => $supplier->id]);
    }

    // --------------------------------------------------------------- account

    public function test_account_type_is_validated(): void
    {
        [$business, $user] = $this->userWithPermissions(['accounts.manage']);

        $this->asActor($user)->post('/accounts', [
            'code' => 'ACC-01',
            'name' => 'Kas Toko',
            'account_type' => 'other',
        ])->assertSessionHasErrors('account_type');

        $this->assertSame(0, Account::query()->count());
    }

    public function test_account_can_be_created_with_valid_type(): void
    {
        [$business, $user] = $this->userWithPermissions(['accounts.manage']);

        foreach (['cash' => 'ACC-KAS', 'bank' => 'ACC-BANK'] as $type => $code) {
            $this->asActor($user)->post('/accounts', [
                'code' => $code,
                'name' => "Akun {$type}",
                'account_type' => $type,
            ])->assertRedirect('/accounts');
        }

        $this->assertSame(2, Account::query()->where('business_id', $business->id)->count());
    }

    /**
     * Akun tidak boleh menyimpan saldo: Handbook v2.0 §8 menetapkan saldo
     * berasal dari mutasi transaksi, bukan masukan form master.
     */
    public function test_account_without_balance_column(): void
    {
        $this->assertFalse(
            Schema::hasColumn('accounts', 'opening_balance'),
            'accounts tidak boleh punya kolom saldo',
        );
    }

    public function test_account_duplicate_code_is_rejected(): void
    {
        [$business, $user] = $this->userWithPermissions(['accounts.manage']);
        $payload = ['code' => 'ACC-DUP', 'name' => 'Kas', 'account_type' => 'cash'];

        $this->asActor($user)->post('/accounts', $payload)->assertRedirect('/accounts');
        $this->asActor($user)->post('/accounts', $payload)->assertSessionHasErrors('code');
    }

    public function test_foreign_account_cannot_be_deleted(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['accounts.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['accounts.manage']);

        $foreign = $this->account($businessB, 'ACC-ASING');

        $this->asActor($userA)->delete("/accounts/{$foreign->id}")->assertNotFound();
        $this->assertNull($foreign->fresh()->deleted_at);
    }

    // ------------------------------------------------------ expense category

    public function test_expense_category_can_be_created_and_listed(): void
    {
        [$business, $user] = $this->userWithPermissions(['expense_categories.manage']);

        $this->asActor($user)->post('/expense-categories', [
            'code' => 'BIAYA-LISTRIK',
            'name' => 'Listrik',
            'is_operating_expense' => true,
        ])->assertRedirect('/expense-categories');

        $row = ExpenseCategory::query()->where('code', 'BIAYA-LISTRIK')->firstOrFail();

        $this->assertTrue($row->is_operating_expense);
        $this->assertSame($business->id, $row->business_id);

        $this->asActor($user)->get('/expense-categories')->assertOk();
    }

    public function test_expense_category_name_is_required(): void
    {
        [$business, $user] = $this->userWithPermissions(['expense_categories.manage']);

        $this->asActor($user)
            ->post('/expense-categories', ['code' => 'BIAYA-X'])
            ->assertSessionHasErrors('name');
    }

    public function test_non_operating_expense_category_is_persisted(): void
    {
        [$business, $user] = $this->userWithPermissions(['expense_categories.manage']);

        $this->asActor($user)->post('/expense-categories', [
            'code' => 'PRIVE',
            'name' => 'Pengambilan Pribadi',
            'is_operating_expense' => false,
        ])->assertRedirect('/expense-categories');

        $this->assertFalse(
            ExpenseCategory::query()->where('code', 'PRIVE')->firstOrFail()->is_operating_expense
        );
    }

    public function test_foreign_expense_category_cannot_be_updated(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['expense_categories.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['expense_categories.manage']);

        $foreign = $this->expenseCategory($businessB, 'BIAYA-ASING');

        $this->asActor($userA)
            ->put("/expense-categories/{$foreign->id}", ['name' => 'Diubah'])
            ->assertNotFound();

        $this->assertSame('Biaya', $foreign->fresh()->name);
    }

    // -------------------------------------------------------- payment method

    public function test_payment_method_type_is_validated(): void
    {
        [$business, $user] = $this->userWithPermissions(['payment_methods.manage']);

        $this->asActor($user)->post('/payment-methods', [
            'code' => 'PM-01',
            'name' => 'Kartu Kredit',
            'method_type' => 'credit_card',
        ])->assertSessionHasErrors('method_type');

        $this->assertSame(0, PaymentMethod::query()->count());
    }

    public function test_payment_method_accepts_all_erd_types(): void
    {
        [$business, $user] = $this->userWithPermissions(['payment_methods.manage']);

        foreach (PaymentMethod::TYPES as $type) {
            $this->asActor($user)->post('/payment-methods', [
                'code' => 'PM-'.Str::upper($type),
                'name' => "Metode {$type}",
                'method_type' => $type,
            ])->assertRedirect('/payment-methods');
        }

        $this->assertSame(count(PaymentMethod::TYPES), PaymentMethod::query()->count());
    }

    public function test_payment_method_duplicate_code_is_rejected(): void
    {
        [$business, $user] = $this->userWithPermissions(['payment_methods.manage']);
        $payload = ['code' => 'PM-DUP', 'name' => 'Tunai', 'method_type' => 'cash'];

        $this->asActor($user)->post('/payment-methods', $payload)->assertRedirect('/payment-methods');
        $this->asActor($user)->post('/payment-methods', $payload)->assertSessionHasErrors('code');
    }

    public function test_foreign_payment_method_cannot_be_deleted(): void
    {
        [$businessA, $userA] = $this->userWithPermissions(['payment_methods.manage']);
        [$businessB, $userB] = $this->userWithPermissions(['payment_methods.manage']);

        $foreign = $this->paymentMethod($businessB, 'PM-ASING');

        $this->asActor($userA)->delete("/payment-methods/{$foreign->id}")->assertNotFound();
        $this->assertNull($foreign->fresh()->deleted_at);
    }

    // ------------------------------------------------------- seeder integrity

    public function test_partner_permission_seeder_is_idempotent_and_owner_only(): void
    {
        [$business, $owner] = $this->userWithPermissions([]);
        $ownerRole = Role::query()->where('id', DB::table('user_roles')->where('user_id', $owner->id)->value('role_id'))->firstOrFail();

        $this->seed(PartnerPermissionSeeder::class);
        $this->seed(PartnerPermissionSeeder::class);

        $codes = array_column(PartnerPermissionSeeder::PERMISSIONS, 'code');

        foreach ($codes as $code) {
            $this->assertSame(
                1,
                Permission::query()->where('code', $code)->count(),
                "permission {$code} harus tepat satu baris setelah seeder dijalankan dua kali",
            );
        }

        $granted = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', $ownerRole->id)
            ->whereIn('permissions.code', $codes)
            ->pluck('permissions.code')
            ->all();

        $this->assertEqualsCanonicalizing($codes, $granted);

        // Tidak ada role lain yang menerima permission FT-03.
        $otherRoles = DB::table('role_permissions')
            ->join('permissions', 'permissions.id', '=', 'role_permissions.permission_id')
            ->where('role_permissions.role_id', '!=', $ownerRole->id)
            ->whereIn('permissions.code', $codes)
            ->count();

        $this->assertSame(0, $otherRoles);
    }

    // ----------------------------------------------------------- helpers

    /**
     * @param  array<int, string>  $codes
     * @return array{0: Business, 1: User}
     */
    private function userWithPermissions(array $codes): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(6),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => $codes === [] ? Role::OWNER : 'Staff '.Str::random(4),
        ]);

        $user = User::query()->create([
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
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);

        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => Str::before($code, '.'),
                    'description' => $code,
                ],
            );

            DB::table('role_permissions')->insert([
                'id' => (string) Str::orderedUuid(),
                'role_id' => $role->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return [$business, $user];
    }

    private function supplier(Business $business, string $code): Supplier
    {
        return Supplier::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code,
            'name' => 'Pemasok',
            'default_due_days' => 0,
            'is_active' => true,
        ]);
    }

    private function account(Business $business, string $code): Account
    {
        return Account::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code,
            'name' => 'Akun',
            'account_type' => 'cash',
            'is_active' => true,
        ]);
    }

    private function expenseCategory(Business $business, string $code): ExpenseCategory
    {
        return ExpenseCategory::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code,
            'name' => 'Biaya',
            'is_operating_expense' => true,
            'is_active' => true,
        ]);
    }

    private function paymentMethod(Business $business, string $code): PaymentMethod
    {
        return PaymentMethod::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code,
            'name' => 'Metode',
            'method_type' => 'cash',
            'is_active' => true,
        ]);
    }

    /**
     * Login sebagai aktor sekaligus memasang versi hak akses di session.
     *
     * Middleware `active` menolak session yang tidak membawa versi terbaru,
     * sehingga test harus meniru sesi hasil login, bukan hanya `actingAs`.
     */
    private function asActor(User $user): static
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }
}
