<?php

namespace Tests\Postgres;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Business;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Harga jual tetap per satuan produk (FT-04, Handbook v2.0).
 *
 * Cakupan scope: satu harga jual aktif per satuan, tanpa tier, diskon,
 * price_lists, harga per pelanggan, maupun tanggal berlaku. Harga disimpan
 * pada `product_units.sale_price` bertipe `numeric(20,4)`.
 *
 * Test ini menutup celah yang tidak tercakup suite FT-02:
 * 1. jalur sukses `PUT /products/{product}/units/{productUnit}` belum punya
 *    test sama sekali (hanya kasus 403);
 * 2. pembulatan diam-diam dan overflow presisi belum diuji.
 */
class ProductPriceHttpTest extends TestCase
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

    // ------------------------------------------------------- hapus tier dll

    /**
     * Handbook v2.0 FT-04: tanpa tier kuantitas, diskon, maupun histori.
     */
    public function test_no_pricing_tables_outside_fixed_price(): void
    {
        foreach (['price_lists', 'price_tiers', 'price_histories'] as $table) {
            $this->assertFalse(
                Schema::hasTable($table),
                "tabel {$table} tidak boleh ada pada scope harga tetap",
            );
        }
    }

    public function test_sale_price_column_is_numeric_20_4(): void
    {
        $row = DB::selectOne(
            "select numeric_precision, numeric_scale from information_schema.columns
             where table_name = 'product_units' and column_name = 'sale_price'"
        );

        $this->assertSame(20, (int) $row->numeric_precision);
        $this->assertSame(4, (int) $row->numeric_scale);
    }

    // ------------------------------------------------------- jalur sukses

    public function test_owner_updates_unit_price_through_endpoint(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-SUCCESS');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => 17500])
            ->assertRedirect('/products');

        $this->assertSame('17500.0000', (string) $base->fresh()->sale_price);
    }

    public function test_owner_updates_packaging_unit_price_independently(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-PACK');
        $dus = $this->unit($business, 'DUS');

        $this->actAs($owner)->post("/products/{$product->id}/units", [
            'unit_id' => $dus->id,
            'conversion_factor' => 12,
            'sale_price' => 18000,
        ])->assertRedirect('/products');

        $pack = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', $dus->id)->sole();

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$pack->id}", ['sale_price' => 20000])
            ->assertRedirect('/products');

        $this->assertSame('20000.0000', (string) $pack->fresh()->sale_price);
        $this->assertSame('0.0000', (string) $base->fresh()->sale_price, 'harga satuan lain tidak boleh ikut berubah');
    }

    public function test_zero_price_is_accepted(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-ZERO');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => 0])
            ->assertRedirect('/products');

        $this->assertSame('0.0000', (string) $base->fresh()->sale_price);
    }

    public function test_maximum_precision_value_is_stored_exactly(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-MAX');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '9999999999999999.9999'])
            ->assertRedirect('/products');

        $this->assertSame('9999999999999999.9999', (string) $base->fresh()->sale_price);
    }

    // ------------------------------------------------- validasi: pembulatan

    /**
     * Regresi: `123.45678` lolos `numeric` lalu disimpan sebagai `123.4568`
     * — pembulatan diam-diam yang dilarang Handbook v2.0 §11.
     */
    public function test_price_with_excess_decimals_is_rejected_not_rounded(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-ROUND');
        $before = (string) $base->sale_price;

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '123.45678'])
            ->assertSessionHasErrors('sale_price');

        $this->assertSame($before, (string) $base->fresh()->sale_price, 'nilai tidak boleh berubah/dibulatkan');
    }

    public function test_price_with_exactly_four_decimals_is_accepted(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-4DP');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '123.4567'])
            ->assertRedirect('/products');

        $this->assertSame('123.4567', (string) $base->fresh()->sale_price);
    }

    public function test_trailing_zeroes_beyond_scale_are_still_accepted(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-TRAIL');

        // `15000.000000` tidak kehilangan nilai saat dipotong ke skala 4.
        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '15000.000000'])
            ->assertRedirect('/products');

        $this->assertSame('15000.0000', (string) $base->fresh()->sale_price);
    }

    // -------------------------------------------------- validasi: overflow

    /**
     * Regresi: `1e30` lolos `numeric` lalu ditolak database sebagai overflow
     * → respons 500. Pengguna harus menerima 422 pada field harga.
     */
    public function test_price_beyond_column_precision_returns_validation_error(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-OVER');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '1e30'])
            ->assertSessionHasErrors('sale_price');

        $this->assertSame('0.0000', (string) $base->fresh()->sale_price);
    }

    public function test_price_with_too_many_integer_digits_returns_validation_error(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-BIGINT');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '99999999999999999.9'])
            ->assertSessionHasErrors('sale_price');
    }

    public function test_negative_price_is_rejected(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-NEG');

        $this->actAs($owner)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => '-1'])
            ->assertSessionHasErrors('sale_price');
    }

    public function test_non_numeric_price_is_rejected(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-NAN');

        foreach (['NaN', 'INF', '-INF', 'abc'] as $bad) {
            $this->actAs($owner)
                ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => $bad])
                ->assertSessionHasErrors('sale_price');
        }
    }

    // ------------------------------------------------------ scope dan akses

    public function test_unit_of_other_product_returns_not_found(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$productA] = $this->productWithBaseUnit($business, 'PRC-A');
        [$productB, $baseB] = $this->productWithBaseUnit($business, 'PRC-B');

        $this->actAs($owner)
            ->put("/products/{$productA->id}/units/{$baseB->id}", ['sale_price' => 1])
            ->assertNotFound();

        $this->assertSame('0.0000', (string) $baseB->fresh()->sale_price);
    }

    public function test_price_change_requires_products_update_permission(): void
    {
        [$business, $viewer] = $this->businessWithOwner(['products.view']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-PERM');

        $this->actAs($viewer)
            ->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => 999999])
            ->assertForbidden();

        $this->assertSame('0.0000', (string) $base->fresh()->sale_price);
    }

    public function test_guest_cannot_change_price(): void
    {
        [$business, $owner] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$product, $base] = $this->productWithBaseUnit($business, 'PRC-GUEST');

        $this->put("/products/{$product->id}/units/{$base->id}", ['sale_price' => 5])
            ->assertRedirect('/login');

        $this->assertSame('0.0000', (string) $base->fresh()->sale_price);
    }

    /**
     * Harga pada satuan produk business lain tidak boleh diubah lewat jalur
     * produk sendiri (product + unit harus konsisten).
     */
    public function test_foreign_product_price_cannot_be_changed(): void
    {
        [$businessA, $ownerA] = $this->businessWithOwner(['products.update', 'products.view', 'products.create']);
        [$businessB] = $this->businessWithOwner(['products.update']);
        [$productB, $baseB] = $this->productWithBaseUnit($businessB, 'PRC-FOREIGN');

        $this->actAs($ownerA)
            ->put("/products/{$productB->id}/units/{$baseB->id}", ['sale_price' => 1])
            ->assertNotFound();

        $this->assertSame('0.0000', (string) $baseB->fresh()->sale_price);
    }

    // ------------------------------------------------------------- helpers

    /**
     * @param  array<int, string>  $codes
     * @return array{0: Business, 1: User}
     */
    private function businessWithOwner(array $codes): array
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
            'name' => 'Staff '.Str::random(4),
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

    /**
     * @return array{0: Product, 1: ProductUnit}
     */
    private function productWithBaseUnit(Business $business, string $sku): array
    {
        $unit = $this->unit($business, 'PCS');

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => $sku,
            'name' => 'Produk '.$sku,
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        $row = ProductUnit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'purchase_price' => 0,
            'sale_price' => 0,
        ]);

        return [$product, $row];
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

    private function actAs(User $user): static
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }
}
