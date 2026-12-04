<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Business;
use App\Models\Category;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Endpoint HTTP master produk, satuan, dan kategori.
 *
 * Membuktikan authorization backend, business scope, dan domain error
 * dipetakan ke respons HTTP yang benar.
 */
class ProductHttpTest extends TestCase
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

    public function test_guest_is_redirected_from_products(): void
    {
        $this->get('/products')->assertRedirect('/login');
    }

    public function test_user_without_products_view_cannot_list_products(): void
    {
        [$business, $user] = $this->userWithoutProductPermissions();

        $this->actAs($user)->get('/products')->assertForbidden();
    }

    public function test_user_without_create_permission_cannot_store_product(): void
    {
        [$business, $user] = $this->userWithoutProductPermissions();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($user)->post('/products', [
            'sku' => 'SKU-NOAUTH',
            'name' => 'Tidak Boleh',
            'base_unit_id' => $unit->id,
        ])->assertForbidden();

        $this->assertDatabaseMissing('products', ['sku' => 'SKU-NOAUTH']);
    }

    public function test_owner_with_permissions_can_list_products(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();

        $this->actAs($owner)->get('/products')->assertOk();
    }

    // ------------------------------------------------------------------ CRUD

    public function test_owner_can_create_product_with_base_unit_and_prices(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-HTTP-1',
            'name' => 'Gula 1kg',
            'base_unit_id' => $unit->id,
            'minimum_stock' => 10,
            'purchase_price' => 12000,
            'sale_price' => 15000,
        ])->assertRedirect('/products');

        $product = Product::query()->where('sku', 'SKU-HTTP-1')->sole();

        $this->assertSame($business->id, $product->business_id);
        $this->assertTrue($product->is_active);

        $row = ProductUnit::query()->where('product_id', $product->id)->sole();
        $this->assertTrue($row->is_base_unit);
        $this->assertSame('1.000000', (string) $row->conversion_factor, 'Satuan dasar selalu faktor 1');
        $this->assertSame('12000.0000', (string) $row->purchase_price);
        $this->assertSame('15000.0000', (string) $row->sale_price);
    }

    public function test_owner_can_update_product_and_deactivate_it(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-UPD-1',
            'name' => 'Nama Awal',
            'base_unit_id' => $unit->id,
        ]);

        $product = Product::query()->where('sku', 'SKU-UPD-1')->sole();

        $this->actAs($owner)->put("/products/{$product->id}", [
            'name' => 'Nama Baru',
            'is_active' => false,
            'sale_price' => 9000,
        ])->assertRedirect('/products');

        $fresh = $product->fresh();
        $this->assertSame('Nama Baru', $fresh->name);
        $this->assertFalse($fresh->is_active);

        $row = ProductUnit::query()->where('product_id', $product->id)->where('is_base_unit', true)->sole();
        $this->assertSame('9000.0000', (string) $row->sale_price);
    }

    public function test_owner_can_delete_product_without_references(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-DEL-1',
            'name' => 'Hapus',
            'base_unit_id' => $unit->id,
        ]);

        $product = Product::query()->where('sku', 'SKU-DEL-1')->sole();

        $this->actAs($owner)->delete("/products/{$product->id}")->assertRedirect('/products');

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_owner_can_add_packaging_unit_with_integer_factor(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $pcs = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-PACK-1',
            'name' => 'Produk Kemasan',
            'base_unit_id' => $pcs->id,
        ]);

        $product = Product::query()->where('sku', 'SKU-PACK-1')->sole();

        $this->actAs($owner)->post("/products/{$product->id}/units", [
            'unit_id' => $dus->id,
            'conversion_factor' => 12,
            'purchase_price' => 34000,
            'sale_price' => 45000,
        ])->assertRedirect('/products');

        $row = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', $dus->id)->sole();

        $this->assertSame('12.000000', (string) $row->conversion_factor);
        $this->assertFalse($row->is_base_unit);
        $this->assertSame('45000.0000', (string) $row->sale_price);
    }

    // ------------------------------------------------------------- validasi

    public function test_store_requires_sku_and_base_unit(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();

        $this->actAs($owner)->post('/products', [])
            ->assertSessionHasErrors(['sku', 'name', 'base_unit_id']);
    }

    public function test_packaging_factor_fraction_is_rejected_by_validation(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $pcs = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-FRAC-HTTP',
            'name' => 'Produk',
            'base_unit_id' => $pcs->id,
        ]);

        $product = Product::query()->where('sku', 'SKU-FRAC-HTTP')->sole();

        $this->actAs($owner)->post("/products/{$product->id}/units", [
            'unit_id' => $dus->id,
            'conversion_factor' => '1.5',
        ])->assertSessionHasErrors('conversion_factor');

        $this->assertSame(1, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    public function test_duplicate_sku_returns_validation_not_server_error(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-DUP-HTTP',
            'name' => 'Pertama',
            'base_unit_id' => $unit->id,
        ])->assertRedirect('/products');

        $response = $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-DUP-HTTP',
            'name' => 'Kedua',
            'base_unit_id' => $unit->id,
        ]);

        // Domain error dipetakan ke pesan validasi pada field `sku`, bukan 500.
        $response->assertSessionHasErrors('sku');
        $this->assertSame(1, Product::query()->where('sku', 'SKU-DUP-HTTP')->count());
    }

    // -------------------------------------------------------- business scope

    public function test_user_cannot_update_product_of_other_business(): void
    {
        [$businessA, $ownerA] = $this->ownerWithBusiness();
        [$businessB, $ownerB] = $this->ownerWithBusiness();

        $unitB = $this->unit($businessB, 'PCS');

        $foreign = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $businessB->id,
            'base_unit_id' => $unitB->id,
            'sku' => 'SKU-FOREIGN',
            'name' => 'Milik B',
        ]);

        $response = $this->actAs($ownerA)->put("/products/{$foreign->id}", ['name' => 'Dibajak']);

        // Business scope ditegakkan sebagai pesan otorisasi, bukan 404 mentah.
        $response->assertSessionHasErrors('authorization');
        $this->assertSame('Milik B', $foreign->fresh()->name);
    }

    public function test_user_cannot_store_product_with_unit_of_other_business(): void
    {
        [$businessA, $ownerA] = $this->ownerWithBusiness();
        [$businessB, $ownerB] = $this->ownerWithBusiness();

        $foreignUnit = $this->unit($businessB, 'PCS');

        $response = $this->actAs($ownerA)->post('/products', [
            'sku' => 'SKU-CROSS-HTTP',
            'name' => 'Lintas Business',
            'base_unit_id' => $foreignUnit->id,
        ]);

        $response->assertSessionHasErrors('authorization');
        $this->assertDatabaseMissing('products', ['sku' => 'SKU-CROSS-HTTP']);
    }

    public function test_product_list_only_shows_own_business(): void
    {
        [$businessA, $ownerA] = $this->ownerWithBusiness();
        [$businessB, $ownerB] = $this->ownerWithBusiness();

        $unitA = $this->unit($businessA, 'PCS');
        $unitB = $this->unit($businessB, 'PCS');

        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $businessA->id,
            'base_unit_id' => $unitA->id,
            'sku' => 'SKU-A-ONLY',
            'name' => 'Produk A',
        ]);

        Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $businessB->id,
            'base_unit_id' => $unitB->id,
            'sku' => 'SKU-B-ONLY',
            'name' => 'Produk B',
        ]);

        $response = $this->actAs($ownerA)->get('/products');

        $response->assertOk();
        $page = $response->viewData('page');
        $skus = array_column($page['props']['products']['data'], 'sku');

        $this->assertContains('SKU-A-ONLY', $skus);
        $this->assertNotContains('SKU-B-ONLY', $skus);
    }

    // ---------------------------------------------------- kategori & satuan

    public function test_owner_can_manage_categories(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();

        $this->actAs($owner)->post('/categories', ['name' => 'Minuman'])
            ->assertRedirect('/categories');

        $category = Category::query()->where('name', 'Minuman')->sole();

        $this->actAs($owner)->put("/categories/{$category->id}", ['name' => 'Minuman Segar'])
            ->assertRedirect('/categories');

        $this->assertSame('Minuman Segar', $category->fresh()->name);

        $this->actAs($owner)->delete("/categories/{$category->id}")
            ->assertRedirect('/categories');

        $this->assertSoftDeleted('categories', ['id' => $category->id]);
    }

    public function test_category_in_use_cannot_be_deleted(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->actAs($owner)->post('/categories', ['name' => 'Dipakai'])->assertRedirect('/categories');
        $category = Category::query()->where('name', 'Dipakai')->sole();

        $this->actAs($owner)->post('/products', [
            'sku' => 'SKU-CAT-HTTP',
            'name' => 'Produk',
            'base_unit_id' => $unit->id,
            'category_id' => $category->id,
        ])->assertRedirect('/products');

        $this->actAs($owner)->delete("/categories/{$category->id}")->assertSessionHasErrors('name');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'deleted_at' => null]);
    }

    public function test_owner_can_manage_units(): void
    {
        [$business, $owner] = $this->ownerWithBusiness();

        $this->actAs($owner)->post('/units', ['code' => 'BOX', 'name' => 'Kotak'])
            ->assertRedirect('/units');

        $unit = Unit::query()->where('code', 'BOX')->sole();

        $this->actAs($owner)->put("/units/{$unit->id}", ['name' => 'Kotak Besar'])
            ->assertRedirect('/units');

        $this->assertSame('Kotak Besar', $unit->fresh()->name);
    }

    public function test_user_without_units_manage_cannot_create_unit(): void
    {
        [$business, $user] = $this->userWithoutProductPermissions();

        $this->actAs($user)->post('/units', ['code' => 'XX', 'name' => 'X'])
            ->assertForbidden();
    }

    // -------------------------------------------------------------- helpers

    private function actAs(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }

    /**
     * @return array{0: Business, 1: User}
     */
    private function ownerWithBusiness(): array
    {
        $business = $this->business();
        $unit = $this->unit($business, 'SEED');

        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => Role::OWNER,
            'is_system_role' => true,
        ]);

        $this->grantProductPermissions($role);

        $user = $this->user($business);
        $this->attachRole($user, $role);

        return [$business, $user];
    }

    /**
     * @return array{0: Business, 1: User}
     */
    private function userWithoutProductPermissions(): array
    {
        $business = $this->business();

        return [$business, $this->user($business)];
    }

    private function business(): Business
    {
        return Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
    }

    private function user(Business $business): User
    {
        return User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);
    }

    private function unit(Business $business, string $code): Unit
    {
        return Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => $code.'-'.Str::upper(Str::random(4)),
            'name' => $code,
            'allows_decimal' => false,
        ]);
    }

    private function attachRole(User $user, Role $role): void
    {
        DB::table('user_roles')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);
    }

    private function grantProductPermissions(Role $role): void
    {
        $codes = [
            'products.view',
            'products.create',
            'products.update',
            'products.delete',
            'categories.manage',
            'units.manage',
        ];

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
    }
}
