<?php

namespace Tests\Postgres;

use App\Exceptions\DomainException;
use App\Models\Business;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Unit;
use App\Models\User;
use App\Services\ProductService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Aturan domain master produk dan satuan.
 *
 * Memakai PostgreSQL karena invarian "tepat satu satuan dasar" dan
 * "faktor satuan dasar = 1" ditegakkan constraint database.
 */
class ProductServiceTest extends TestCase
{
    use DatabaseTruncation;

    private ProductService $service;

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

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $this->service = app(ProductService::class);
    }

    // ---------------------------------------------------------------- create

    public function test_create_product_creates_base_unit_row_atomically(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-001',
            'name' => 'Gula 1kg',
            'minimum_stock' => 5,
        ]);

        $this->assertSame('SKU-001', $product->sku);
        $this->assertSame($business->id, $product->business_id);
        $this->assertSame($unit->id, $product->base_unit_id);

        $this->assertDatabaseHas('product_units', [
            'product_id' => $product->id,
            'unit_id' => $unit->id,
            'is_base_unit' => true,
        ]);

        $baseUnit = ProductUnit::query()->where('product_id', $product->id)->sole();
        $this->assertSame('1.000000', (string) $baseUnit->conversion_factor);
    }

    public function test_create_product_rejects_unit_from_other_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        [, $otherActor] = $this->actorWithBusiness();
        $foreignUnit = $this->unit(Business::query()->find($otherActor->business_id), 'PCS-X');

        $this->expectException(DomainException::class);

        $this->service->create($actor, [
            'base_unit_id' => $foreignUnit->id,
            'sku' => 'SKU-X',
            'name' => 'Produk lintas business',
        ]);
    }

    public function test_create_product_rejects_category_from_other_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        [, $otherActor] = $this->actorWithBusiness();
        $foreignCategory = Category::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $otherActor->business_id,
            'name' => 'Kategori Asing',
        ]);

        $this->expectException(DomainException::class);

        $this->service->create($actor, [
            'base_unit_id' => $unit->id,
            'category_id' => $foreignCategory->id,
            'sku' => 'SKU-CAT',
            'name' => 'Produk kategori asing',
        ]);
    }

    public function test_duplicate_sku_in_same_business_is_rejected_as_domain_error(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $this->service->create($actor, [
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-DUP',
            'name' => 'Produk A',
        ]);

        try {
            $this->service->create($actor, [
                'base_unit_id' => $unit->id,
                'sku' => 'SKU-DUP',
                'name' => 'Produk B',
            ]);
            $this->fail('SKU duplikat seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('SKU_DUPLICATE', $e->errorCode);
            $this->assertSame(422, $e->status);
        }

        $this->assertSame(1, Product::query()->where('sku', 'SKU-DUP')->count());
    }

    public function test_same_sku_allowed_in_different_business(): void
    {
        [$businessA, $actorA] = $this->actorWithBusiness();
        [$businessB, $actorB] = $this->actorWithBusiness();

        $unitA = $this->unit($businessA, 'PCS');
        $unitB = $this->unit($businessB, 'PCS');

        $a = $this->service->create($actorA, ['base_unit_id' => $unitA->id, 'sku' => 'SKU-SAMA', 'name' => 'A']);
        $b = $this->service->create($actorB, ['base_unit_id' => $unitB->id, 'sku' => 'SKU-SAMA', 'name' => 'B']);

        $this->assertNotSame($a->id, $b->id);
        $this->assertSame(2, Product::query()->where('sku', 'SKU-SAMA')->count());
    }

    // ---------------------------------------------------------------- update

    public function test_update_product_changes_name_and_minimum_stock(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id,
            'sku' => 'SKU-UPD',
            'name' => 'Nama Lama',
            'minimum_stock' => 1,
        ]);

        $updated = $this->service->update($actor, $product, [
            'name' => 'Nama Baru',
            'minimum_stock' => 9,
        ]);

        $this->assertSame('Nama Baru', $updated->name);
        $this->assertSame('9.000000', (string) $updated->minimum_stock);
        $this->assertSame('SKU-UPD', $updated->sku, 'SKU tidak berubah bila tidak dikirim');
    }

    public function test_update_product_rejects_other_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');
        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id, 'sku' => 'SKU-OWN', 'name' => 'Milik A',
        ]);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->update($intruder, $product, ['name' => 'Dibajak']);
    }

    // ------------------------------------------------------------ units

    public function test_add_packaging_unit_with_positive_factor(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-DUS', 'name' => 'Produk DUS',
        ]);

        $pack = $this->service->addUnit($actor, $product, $dus->id, 12);

        $this->assertFalse($pack->is_base_unit);
        $this->assertSame('12.000000', (string) $pack->conversion_factor);
        $this->assertSame(2, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    public function test_add_unit_rejects_zero_factor(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-Z', 'name' => 'P',
        ]);

        $this->expectException(DomainException::class);

        $this->service->addUnit($actor, $product, $dus->id, 0);
    }

    public function test_add_unit_rejects_negative_factor(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-N', 'name' => 'P',
        ]);

        $this->expectException(DomainException::class);

        $this->service->addUnit($actor, $product, $dus->id, -5);
    }

    public function test_add_unit_rejects_factor_of_one_for_packaging(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $other = $this->unit($business, 'BOX');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-ONE', 'name' => 'P',
        ]);

        // Faktor 1 hanya sah untuk satuan dasar yang dibuat bersama produk.
        try {
            $this->service->addUnit($actor, $product, $other->id, 1);
            $this->fail('Satuan kemasan dengan faktor 1 seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('CONVERSION_FACTOR_INVALID', $e->errorCode);
        }

        $this->assertSame(1, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function nonIntegerFactors(): array
    {
        return [
            'setengah' => ['0.5'],
            'satu setengah' => ['1.5'],
            'dua koma dua lima' => ['2.25'],
        ];
    }

    #[DataProvider('nonIntegerFactors')]
    public function test_add_unit_rejects_non_integer_factor(string $factor): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-FRAC-'.$factor, 'name' => 'P',
        ]);

        try {
            $this->service->addUnit($actor, $product, $dus->id, $factor);
            $this->fail('Faktor non-integer seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('CONVERSION_FACTOR_NOT_INTEGER', $e->errorCode);
        }
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function integerFactors(): array
    {
        return [
            'enam' => [6],
            'dua belas' => [12],
            'dua puluh empat' => [24],
        ];
    }

    #[DataProvider('integerFactors')]
    public function test_add_unit_accepts_positive_integer_factor(int $factor): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-INT-'.$factor, 'name' => 'P',
        ]);

        $pack = $this->service->addUnit($actor, $product, $dus->id, $factor);

        $this->assertSame($factor, (int) $pack->conversion_factor);
    }

    // ----------------------------------------------------------------- harga

    public function test_create_stores_purchase_and_sale_price_on_base_unit(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id,
            'sku' => 'SKU-PRC',
            'name' => 'Produk Harga',
            'purchase_price' => 12000,
            'sale_price' => 15000,
        ]);

        $row = ProductUnit::query()->where('product_id', $product->id)->where('is_base_unit', true)->sole();

        $this->assertSame('12000.0000', (string) $row->purchase_price);
        $this->assertSame('15000.0000', (string) $row->sale_price);
    }

    public function test_each_unit_can_hold_different_prices(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id,
            'sku' => 'SKU-MULTI',
            'name' => 'Produk Multi Satuan',
            'purchase_price' => 3000,
            'sale_price' => 4000,
        ]);

        $this->service->addUnit($actor, $product, $dus->id, 12, [
            'purchase_price' => 34000,
            'sale_price' => 45000,
        ]);

        $baseRow = ProductUnit::query()->where('product_id', $product->id)->where('is_base_unit', true)->sole();
        $dusRow = ProductUnit::query()->where('product_id', $product->id)->where('unit_id', $dus->id)->sole();

        $this->assertSame('3000.0000', (string) $baseRow->purchase_price);
        $this->assertSame('34000.0000', (string) $dusRow->purchase_price);
        $this->assertSame('4000.0000', (string) $baseRow->sale_price);
        $this->assertSame('45000.0000', (string) $dusRow->sale_price);
    }

    public function test_update_changes_base_unit_prices(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-PRCUPD', 'name' => 'P',
        ]);

        $this->service->update($actor, $product, [
            'purchase_price' => 500,
            'sale_price' => 750,
        ]);

        $row = ProductUnit::query()->where('product_id', $product->id)->where('is_base_unit', true)->sole();

        $this->assertSame('500.0000', (string) $row->purchase_price);
        $this->assertSame('750.0000', (string) $row->sale_price);
    }

    public function test_update_unit_prices_changes_packaging_price_only(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-PU', 'name' => 'P',
            'sale_price' => 1000,
        ]);

        $pack = $this->service->addUnit($actor, $product, $dus->id, 12, ['sale_price' => 11000]);

        $this->service->updateUnitPrices($actor, $product, $pack, ['sale_price' => 12500]);

        $this->assertSame('12500.0000', (string) $pack->fresh()->sale_price);

        $baseRow = ProductUnit::query()->where('product_id', $product->id)->where('is_base_unit', true)->sole();
        $this->assertSame('1000.0000', (string) $baseRow->sale_price, 'Harga satuan lain tidak ikut berubah');
    }

    public function test_update_unit_prices_rejects_unit_of_other_product(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $productA = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-A', 'name' => 'A',
        ]);
        $productB = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-B', 'name' => 'B',
        ]);

        $rowOfB = $this->service->addUnit($actor, $productB, $dus->id, 12);

        $this->expectException(DomainException::class);

        $this->service->updateUnitPrices($actor, $productA, $rowOfB, ['sale_price' => 1]);
    }

    // ---------------------------------------------------------------- status

    public function test_product_is_active_by_default(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-ACT', 'name' => 'P',
        ]);

        $this->assertTrue($product->is_active);
    }

    public function test_product_can_be_deactivated_and_reactivated(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-TOGGLE', 'name' => 'P',
        ]);

        $this->service->update($actor, $product, ['is_active' => false]);
        $this->assertFalse($product->fresh()->is_active);

        $this->service->update($actor, $product, ['is_active' => true]);
        $this->assertTrue($product->fresh()->is_active);
    }

    public function test_deactivated_product_keeps_its_rows(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-KEEP', 'name' => 'P',
        ]);

        $this->service->update($actor, $product, ['is_active' => false]);

        // Nonaktif bukan arsip: baris tetap ada dan satuan tetap terpasang.
        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertSame(1, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    public function test_minimum_stock_is_stored_with_decimal_precision(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id,
            'sku' => 'SKU-MIN',
            'name' => 'P',
            'minimum_stock' => '12.5',
        ]);

        $this->assertSame('12.500000', (string) $product->fresh()->minimum_stock);
    }

    public function test_add_unit_rejects_duplicate_unit(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-DUPU', 'name' => 'P',
        ]);

        $this->service->addUnit($actor, $product, $dus->id, 12);

        $this->expectException(DomainException::class);

        $this->service->addUnit($actor, $product, $dus->id, 24);
    }

    public function test_add_unit_rejects_unit_from_other_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-CROSS', 'name' => 'P',
        ]);

        [, $otherActor] = $this->actorWithBusiness();
        $foreignUnit = $this->unit(Business::query()->find($otherActor->business_id), 'DUS-X');

        $this->expectException(DomainException::class);

        $this->service->addUnit($actor, $product, $foreignUnit->id, 12);
    }

    public function test_base_unit_cannot_be_removed(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-BASE', 'name' => 'P',
        ]);

        $baseRow = ProductUnit::query()->where('product_id', $product->id)->sole();

        $this->expectException(DomainException::class);

        $this->service->removeUnit($actor, $product, $baseRow);
    }

    public function test_packaging_unit_can_be_removed(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $base = $this->unit($business, 'PCS');
        $dus = $this->unit($business, 'DUS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $base->id, 'sku' => 'SKU-RM', 'name' => 'P',
        ]);

        $pack = $this->service->addUnit($actor, $product, $dus->id, 12);

        $this->service->removeUnit($actor, $product, $pack);

        $this->assertDatabaseMissing('product_units', ['id' => $pack->id]);
        $this->assertSame(1, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    // ---------------------------------------------------------------- delete

    public function test_delete_unreferenced_product_removes_product_and_units(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id, 'sku' => 'SKU-DEL', 'name' => 'Hapus Saya',
        ]);

        $this->service->delete($actor, $product, []);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
        $this->assertSame(0, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    public function test_delete_referenced_product_is_rejected(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id, 'sku' => 'SKU-REF', 'name' => 'Berhistori',
        ]);

        // Tabel nyata yang akan menjadi sumber referensi transaksi: setiap
        // baris `product_units` menunjuk produk. Dipakai di sini agar guard
        // diuji terhadap kondisi database sebenarnya, bukan label karangan.
        try {
            $this->service->delete($actor, $product, ['product_units']);
            $this->fail('Produk yang masih direferensikan seharusnya ditolak');
        } catch (DomainException $e) {
            $this->assertSame('PRODUCT_REFERENCED', $e->errorCode);
            $this->assertSame(422, $e->status);
        }

        $this->assertDatabaseHas('products', ['id' => $product->id]);
        $this->assertSame(1, ProductUnit::query()->where('product_id', $product->id)->count());
    }

    public function test_delete_without_reference_sources_still_works_for_unreferenced_product(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id, 'sku' => 'SKU-CLEAN', 'name' => 'Tanpa Referensi',
        ]);

        // Tidak ada tabel transaksi yang menunjuk produk ini.
        $this->service->delete($actor, $product, []);

        $this->assertDatabaseMissing('products', ['id' => $product->id]);
    }

    public function test_delete_rejects_other_business(): void
    {
        [$business, $actor] = $this->actorWithBusiness();
        $unit = $this->unit($business, 'PCS');

        $product = $this->service->create($actor, [
            'base_unit_id' => $unit->id, 'sku' => 'SKU-PROT', 'name' => 'Dilindungi',
        ]);

        [, $intruder] = $this->actorWithBusiness();

        $this->expectException(DomainException::class);

        $this->service->delete($intruder, $product, []);
    }

    // --------------------------------------------------------------- helpers

    /**
     * @return array{0: Business, 1: User}
     */
    private function actorWithBusiness(): array
    {
        $business = Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);

        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Aktor',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        return [$business, $user];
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
}
