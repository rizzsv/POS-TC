<?php

namespace Tests\Postgres;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Struktur master produk dan satuan pada PostgreSQL.
 *
 * Constraint yang dibuktikan di sini bersifat PostgreSQL-specific
 * (CHECK constraint dan partial unique index), sehingga suite memakai
 * phpunit.concurrency.xml dengan database temancanggih_test — bukan
 * SQLite yang dipakai suite FT-01.
 */
class ProductSchemaTest extends TestCase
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

    private function assertPgsql(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
    }

    public function test_migration_creates_all_ft02_tables(): void
    {
        $this->assertPgsql();

        foreach (['units', 'categories', 'products', 'product_units'] as $table) {
            $this->assertTrue(
                DB::getSchemaBuilder()->hasTable($table),
                "Tabel {$table} harus ada",
            );
        }
    }

    public function test_products_has_no_soft_delete_or_archive_columns(): void
    {
        $this->assertPgsql();

        $columns = $this->columnNames('products');

        // Keputusan Project Owner §B: tanpa archive dan tanpa soft delete.
        $this->assertNotContains('deleted_at', $columns);
        $this->assertNotContains('status', $columns);

        // Field yang dilarang meskipun tersedia di ERD.
        foreach (['brand_id', 'default_supplier_id', 'image_attachment_id', 'shelf_location', 'target_stock', 'is_sellable'] as $forbidden) {
            $this->assertNotContains($forbidden, $columns);
        }
    }

    public function test_sku_is_unique_per_business_not_globally(): void
    {
        $this->assertPgsql();

        $indexes = DB::select(
            "select indexdef from pg_indexes where tablename = 'products'"
        );
        $defs = implode("\n", array_map(fn ($row) => (string) $row->indexdef, $indexes));

        $this->assertStringContainsString('UNIQUE', $defs);
        $this->assertMatchesRegularExpression(
            '/UNIQUE INDEX[^)]*\(business_id, sku\)/',
            $defs,
            'SKU harus unik dalam kombinasi business_id dan sku',
        );
    }

    public function test_conversion_factor_must_be_positive(): void
    {
        $this->assertPgsql();

        [, $business] = $this->seedProductContext();
        $product = $this->insertProduct($business, 'SKU-CHK-1');

        $this->expectException(QueryException::class);

        DB::table('product_units')->insert([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product,
            'unit_id' => $this->insertUnit($business, 'PCS-CHK'),
            'conversion_factor' => 0,
            'is_base_unit' => false,
            'allows_decimal' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_base_unit_factor_must_be_one(): void
    {
        $this->assertPgsql();

        [, $business] = $this->seedProductContext();
        $product = $this->insertProduct($business, 'SKU-CHK-2');

        $this->expectException(QueryException::class);

        DB::table('product_units')->insert([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product,
            'unit_id' => $this->insertUnit($business, 'PCS-CHK2'),
            'conversion_factor' => 12,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_at_most_one_base_unit_per_product(): void
    {
        $this->assertPgsql();

        [, $business] = $this->seedProductContext();
        $product = $this->insertProduct($business, 'SKU-CHK-3');
        $unitA = $this->insertUnit($business, 'PCS-A');
        $unitB = $this->insertUnit($business, 'PCS-B');

        DB::table('product_units')->insert([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product,
            'unit_id' => $unitA,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->expectException(QueryException::class);

        DB::table('product_units')->insert([
            'id' => (string) Str::orderedUuid(),
            'product_id' => $product,
            'unit_id' => $unitB,
            'conversion_factor' => 1,
            'is_base_unit' => true,
            'allows_decimal' => false,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_product_foreign_key_rejects_unknown_business(): void
    {
        $this->assertPgsql();

        $this->expectException(QueryException::class);

        DB::table('products')->insert([
            'id' => (string) Str::orderedUuid(),
            'business_id' => (string) Str::orderedUuid(),
            'base_unit_id' => (string) Str::orderedUuid(),
            'sku' => 'SKU-FK',
            'name' => 'Produk FK',
            'minimum_stock' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_category_name_is_unique_per_business(): void
    {
        $this->assertPgsql();

        [, $business] = $this->seedProductContext();

        $this->insertCategory($business, 'Minuman');

        $this->expectException(QueryException::class);

        $this->insertCategory($business, 'Minuman');
    }

    /**
     * @return array<int, string>
     */
    private function columnNames(string $table): array
    {
        $rows = DB::select(
            'select column_name from information_schema.columns where table_name = ?',
            [$table],
        );

        return array_map(fn ($row) => (string) $row->column_name, $rows);
    }

    /**
     * @return array{0: string, 1: string} [businessId, businessCode]
     */
    private function seedProductContext(): array
    {
        $businessId = (string) Str::orderedUuid();

        DB::table('businesses')->insert([
            'id' => $businessId,
            'code' => 'BIZ-'.$businessId,
            'name' => 'Business Test',
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$businessId, $businessId];
    }

    private function insertUnit(string $businessId, string $code): string
    {
        $id = (string) Str::orderedUuid();

        DB::table('units')->insert([
            'id' => $id,
            'business_id' => $businessId,
            'code' => $code,
            'name' => $code,
            'allows_decimal' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function insertProduct(string $businessId, string $sku): string
    {
        $id = (string) Str::orderedUuid();

        DB::table('products')->insert([
            'id' => $id,
            'business_id' => $businessId,
            'base_unit_id' => $this->insertUnit($businessId, 'U-'.$sku),
            'sku' => $sku,
            'name' => 'Produk '.$sku,
            'minimum_stock' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function insertCategory(string $businessId, string $name): string
    {
        $id = (string) Str::orderedUuid();

        DB::table('categories')->insert([
            'id' => $id,
            'business_id' => $businessId,
            'name' => $name,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }
}
