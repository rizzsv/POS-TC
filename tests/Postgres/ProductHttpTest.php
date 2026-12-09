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

    /**
     * AC-SEC-02: pengguna dengan `dashboard.view` menerima `purchase_price`
     * pada payload Inertia `/products`.
     */
    public function test_products_index_exposes_purchase_price_for_user_with_dashboard_view(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view', 'dashboard.view']);
        $unit = $this->unit($business, 'PCS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-SEC-ALLOW',
            'name' => 'Produk Dengan HPP',
            'is_active' => true,
        ]);

        ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'purchase_price' => '12500.0000',
            'sale_price' => '18000.0000',
            'is_active' => true,
        ]);

        $response = $this->actAs($user)->get('/products');

        $response->assertOk();

        $body = (string) $response->getContent();
        $this->assertStringContainsString('purchase_price', $body);
        $this->assertStringContainsString('12500.0000', $body);
        $this->assertStringContainsString('18000.0000', $body);
    }

    /**
     * AC-SEC-02: pengguna tanpa `dashboard.view` tidak boleh menerima key
     * maupun nilai `purchase_price` pada raw Inertia response `/products`.
     */
    public function test_products_index_omits_purchase_price_for_user_without_dashboard_view(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);
        $unit = $this->unit($business, 'PCS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-SEC-DENY',
            'name' => 'Produk Tanpa HPP',
            'is_active' => true,
        ]);

        ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'purchase_price' => '12500.0000',
            'sale_price' => '18000.0000',
            'is_active' => true,
        ]);

        $response = $this->actAs($user)->get('/products');

        $response->assertOk();

        $body = (string) $response->getContent();
        $this->assertStringNotContainsString('purchase_price', $body);
        $this->assertStringNotContainsString('12500', $body);
        $this->assertStringContainsString('18000.0000', $body);
    }

    // ------------------------------------------- authorization: mutasi tanpa hak

    /**
     * Regresi: `destroy` sebelumnya tidak memeriksa permission sama sekali,
     * sehingga kasir tanpa `products.delete` dapat menghapus produk.
     */
    public function test_user_without_products_delete_cannot_delete_product(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);
        $unit = $this->unit($business, 'PCS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-NODEL',
            'name' => 'Tidak Boleh Dihapus',
            'is_active' => true,
        ]);

        $this->actAs($user)->delete("/products/{$product->id}")->assertForbidden();

        // Penolakan tidak boleh meninggalkan perubahan data.
        $this->assertDatabaseHas('products', ['id' => $product->id]);
    }

    public function test_user_without_units_manage_cannot_delete_unit(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'SPR',
            'name' => 'Spare',
            'allows_decimal' => false,
        ]);

        $this->actAs($user)->delete("/units/{$unit->id}")->assertForbidden();

        $this->assertDatabaseHas('units', ['id' => $unit->id]);
    }

    public function test_user_without_categories_manage_cannot_delete_category(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);

        $category = Category::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Kategori Terlindungi',
        ]);

        $this->actAs($user)->delete("/categories/{$category->id}")->assertForbidden();

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_user_without_products_update_cannot_add_unit(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);
        $pcs = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $pcs->id,
            'sku' => 'SKU-NOADD',
            'name' => 'Produk',
            'is_active' => true,
        ]);

        $this->actAs($user)->post("/products/{$product->id}/units", [
            'unit_id' => $dus->id,
            'conversion_factor' => 12,
        ])->assertForbidden();

        $this->assertSame(0, ProductUnit::query()->where('unit_id', $dus->id)->count());
    }

    public function test_user_without_products_update_cannot_change_unit_price(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);
        $pcs = $this->unit($business, 'PCS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $pcs->id,
            'sku' => 'SKU-NOPRICE',
            'name' => 'Produk',
            'is_active' => true,
        ]);

        $baseRow = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $pcs->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 1000,
            'sale_price' => 1500,
        ]);

        $this->actAs($user)->put("/products/{$product->id}/units/{$baseRow->id}", [
            'sale_price' => 999999,
        ])->assertForbidden();

        $this->assertSame('1500.0000', $baseRow->fresh()->sale_price);
    }

    public function test_user_without_products_update_cannot_delete_product_unit(): void
    {
        [$business, $user] = $this->userWithOnly(['products.view']);
        $pcs = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $pcs->id,
            'sku' => 'SKU-NOREMOVE',
            'name' => 'Produk',
            'is_active' => true,
        ]);

        $row = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $dus->id,
            'conversion_factor' => 12,
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);

        $this->actAs($user)->delete("/products/{$product->id}/units/{$row->id}")->assertForbidden();

        $this->assertDatabaseHas('product_units', ['id' => $row->id]);
    }

    public function test_mass_assignment_of_business_id_is_ignored(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        [, $otherUser] = $this->ownerWithBusiness();
        $unit = $this->unit($business, 'PCS');

        // business_id penyerang dikirim di body; harus diabaikan dan produk
        // tetap milik business aktor.
        $this->actAs($user)->post('/products', [
            'sku' => 'SKU-MASS',
            'name' => 'Produk Mass Assignment',
            'base_unit_id' => $unit->id,
            'business_id' => $otherUser->business_id,
        ])->assertRedirect('/products');

        $product = Product::query()->where('sku', 'SKU-MASS')->sole();

        $this->assertSame($business->id, $product->business_id);
        $this->assertNotSame($otherUser->business_id, $product->business_id);
    }

    // ------------------------------------------------- list, search, filter
    public function test_product_list_searches_by_name_and_sku(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        $unit = Unit::query()->where('business_id', $business->id)->firstOrFail();

        $this->createProduct($business, $unit, 'SKU-ALPHA', 'Minyak Goreng');
        $this->createProduct($business, $unit, 'SKU-BETA', 'Beras Premium');
        $this->createProduct($business, $unit, 'SKU-GAMMA', 'Gula Pasir');

        $byName = $this->actAs($user)->get('/products?search=Minyak');
        $byName->assertOk();
        $names = array_column($byName->viewData('page')['props']['products']['data'], 'name');
        $this->assertSame(['Minyak Goreng'], $names);

        $bySku = $this->actAs($user)->get('/products?search=SKU-BETA');
        $bySku->assertOk();
        $this->assertSame(
            ['Beras Premium'],
            array_column($bySku->viewData('page')['props']['products']['data'], 'name'),
        );
    }

    public function test_product_search_is_case_insensitive(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        $unit = Unit::query()->where('business_id', $business->id)->firstOrFail();

        $this->createProduct($business, $unit, 'SKU-MIX', 'Kecap Manis');

        $response = $this->actAs($user)->get('/products?search=kecap');
        $response->assertOk();
        $this->assertSame(
            ['Kecap Manis'],
            array_column($response->viewData('page')['props']['products']['data'], 'name'),
        );
    }

    public function test_product_list_filters_by_category(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        $unit = Unit::query()->where('business_id', $business->id)->firstOrFail();

        $category = Category::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Sembako',
        ]);

        $this->createProduct($business, $unit, 'SKU-IN', 'Produk Kategori', $category->id);
        $this->createProduct($business, $unit, 'SKU-OUT', 'Produk Tanpa Kategori');

        $response = $this->actAs($user)->get('/products?category='.$category->id);
        $response->assertOk();
        $this->assertSame(
            ['Produk Kategori'],
            array_column($response->viewData('page')['props']['products']['data'], 'name'),
        );
    }

    public function test_product_list_paginates_twenty_per_page(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        $unit = Unit::query()->where('business_id', $business->id)->firstOrFail();

        foreach (range(1, 25) as $i) {
            $this->createProduct($business, $unit, sprintf('SKU-%03d', $i), sprintf('Produk %03d', $i));
        }

        $first = $this->actAs($user)->get('/products');
        $first->assertOk();
        $firstProps = $first->viewData('page')['props']['products'];

        $this->assertCount(20, $firstProps['data']);
        $this->assertSame(25, $firstProps['total']);
        $this->assertSame(2, $firstProps['last_page']);

        $second = $this->actAs($user)->get('/products?page=2');
        $second->assertOk();
        $this->assertCount(5, $second->viewData('page')['props']['products']['data']);
    }

    public function test_pagination_keeps_search_query_in_next_page_links(): void
    {
        [$business, $user] = $this->ownerWithBusiness();
        $unit = Unit::query()->where('business_id', $business->id)->firstOrFail();

        foreach (range(1, 22) as $i) {
            $this->createProduct($business, $unit, sprintf('SKU-%03d', $i), sprintf('Cari %03d', $i));
        }

        $response = $this->actAs($user)->get('/products?search=Cari');
        $response->assertOk();

        $nextPageUrl = $response->viewData('page')['props']['products']['next_page_url'];

        $this->assertNotNull($nextPageUrl);
        $this->assertStringContainsString('search=Cari', $nextPageUrl);
    }

    public function test_search_does_not_leak_other_business_products(): void
    {
        [$businessA, $userA] = $this->ownerWithBusiness();
        [$businessB] = $this->ownerWithBusiness();

        $unitA = Unit::query()->where('business_id', $businessA->id)->firstOrFail();
        $unitB = Unit::query()->where('business_id', $businessB->id)->firstOrFail();

        $this->createProduct($businessA, $unitA, 'SKU-SAME', 'Produk A');
        $this->createProduct($businessB, $unitB, 'SKU-SAME', 'Produk B');

        $response = $this->actAs($userA)->get('/products?search=Produk');
        $response->assertOk();

        $names = array_column($response->viewData('page')['props']['products']['data'], 'name');

        $this->assertSame(['Produk A'], $names);
    }

    private function createProduct(
        Business $business,
        Unit $unit,
        string $sku,
        string $name,
        ?string $categoryId = null,
    ): Product {
        return Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'category_id' => $categoryId,
            'base_unit_id' => $unit->id,
            'sku' => $sku,
            'name' => $name,
            'is_active' => true,
        ]);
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
        $this->grantPermissions($role, [
            'products.view',
            'products.create',
            'products.update',
            'products.delete',
            'categories.manage',
            'units.manage',
        ]);
    }

    /**
     * Memberi role hanya permission yang disebut, agar skenario "login tanpa
     * permission" tidak ikut memperoleh hak akses lain.
     *
     * @param  array<int, string>  $codes
     */
    private function grantPermissions(Role $role, array $codes): void
    {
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

    /**
     * User dalam satu business dengan permission terbatas pada $codes.
     *
     * @param  array<int, string>  $codes
     * @return array{0: Business, 1: User}
     */
    private function userWithOnly(array $codes): array
    {
        $business = $this->business();

        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Terbatas '.Str::upper(Str::random(4)),
            'is_system_role' => false,
        ]);

        $this->grantPermissions($role, $codes);

        $user = $this->user($business);
        $this->attachRole($user, $role);

        return [$business, $user];
    }
}
