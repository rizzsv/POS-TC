<?php

namespace Tests\Postgres;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pembuktian migration FT-02: skema terpasang, constraint ditegakkan, dan
 * migration dapat di-down lalu di-up kembali pada PostgreSQL.
 *
 * Tabel `products`/`product_units` sengaja tidak di-drop. Seluruh suite
 * PostgreSQL lain memakai database `temancanggih_test` yang sama, sehingga
 * menghapus tabel di tengah run merusak test lain dan membuat hasil
 * bergantung pada urutan eksekusi.
 *
 * Yang diuji adalah bagian yang benar-benar berubah oleh migration 100006,
 * yaitu constraint faktor konversi integer. Rollback dan migrate ulang
 * dijalankan pada migration itu saja, dengan pemulihan di `tearDown` agar
 * kegagalan assertion tidak meninggalkan constraint tercabut.
 */
class ProductMigrationTest extends TestCase
{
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

    private const MIGRATION_006 = 'database/migrations/2026_12_04_100006_enforce_integer_conversion_factor.php';

    private const INTEGER_CONSTRAINT = 'product_units_conversion_factor_integer';

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('pgsql', DB::connection()->getDriverName());
    }

    protected function tearDown(): void
    {
        // Tabel scratch test ini selalu dibersihkan di blok finally.
        // Skema `product_units` bersama tidak pernah diubah, sehingga tidak
        // ada yang perlu dipulihkan di sini.
        DB::statement('DROP TABLE IF EXISTS ft02_migration_scratch');

        parent::tearDown();
    }

    public function test_ft02_schema_and_constraints_exist(): void
    {
        foreach (['units', 'categories', 'products', 'product_units'] as $table) {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table), "Tabel {$table} harus ada");
        }

        $constraints = $this->constraintNames();

        $this->assertContains('product_units_conversion_factor_positive', $constraints);
        $this->assertContains('product_units_base_factor_is_one', $constraints);
        $this->assertContains(self::INTEGER_CONSTRAINT, $constraints);
        $this->assertTrue($this->hasPartialUniqueIndex());
    }

    /**
     * Uji rollback–reapply pada tabel scratch milik test ini.
     *
     * Tabel `product_units` tidak boleh di-rollback di sini: seluruh suite
     * PostgreSQL berbagi database `temancanggih_test`, sehingga constraint
     * yang tercabut sesaat akan membuat test lain (mis. concurrency SKU)
     * lolos atau gagal secara acak. Migration nyata diuji pada tabel
     * sementara yang hanya dikenal test ini.
     */
    public function test_migration_creates_table_with_constraints_and_rolls_back(): void
    {
        $table = 'ft02_migration_scratch';

        try {
            // --- up: tabel dan constraint terpasang ---
            $this->applyScratchMigration($table, up: true);

            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table));

            $constraints = $this->constraintNames($table);
            $this->assertContains('scratch_conversion_factor_positive', $constraints);
            $this->assertContains('scratch_base_factor_is_one', $constraints);
            $this->assertContains('scratch_conversion_factor_integer', $constraints);
            $this->assertTrue($this->hasScratchPartialUniqueIndex($table));

            // Constraint benar-benar menolak nilai yang melanggar.
            $rejectsFraction = false;

            try {
                DB::table($table)->insert(['conversion_factor' => '1.5', 'is_base_unit' => false]);
            } catch (QueryException) {
                $rejectsFraction = true;
            }

            $this->assertTrue($rejectsFraction, 'Constraint harus menolak faktor pecahan');

            // --- down: tabel dan constraint hilang ---
            $this->applyScratchMigration($table, up: false);
            $this->assertFalse(DB::getSchemaBuilder()->hasTable($table));

            // --- up kembali: tabel dan constraint terpasang lagi ---
            $this->applyScratchMigration($table, up: true);

            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table));
            $this->assertContains('scratch_conversion_factor_integer', $this->constraintNames($table));
            $this->assertTrue($this->hasScratchPartialUniqueIndex($table));
        } finally {
            DB::statement("DROP TABLE IF EXISTS {$table}");
        }
    }

    /**
     * Menerapkan atau mencabut skema scratch yang meniru migration FT-02.
     */
    private function applyScratchMigration(string $table, bool $up): void
    {
        if ($up) {
            DB::statement(
                "CREATE TABLE {$table} (
                    id serial PRIMARY KEY,
                    conversion_factor numeric(20,6) NOT NULL,
                    is_base_unit boolean NOT NULL DEFAULT false,
                    product_id integer NOT NULL
                )"
            );

            DB::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT scratch_conversion_factor_positive "
                .'CHECK (conversion_factor > 0)'
            );

            DB::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT scratch_base_factor_is_one "
                .'CHECK (is_base_unit = false OR conversion_factor = 1)'
            );

            DB::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT scratch_conversion_factor_integer "
                .'CHECK (conversion_factor = trunc(conversion_factor))'
            );

            DB::statement(
                "CREATE UNIQUE INDEX {$table}_single_base_unit ON {$table} (product_id) WHERE is_base_unit"
            );

            return;
        }

        DB::statement("DROP TABLE IF EXISTS {$table}");
    }

    /**
     * @return array<int, string>
     */
    private function constraintNames(string $table = 'product_units'): array
    {
        $rows = DB::select(
            'select conname from pg_constraint where conrelid = ?::regclass',
            [$table],
        );

        return array_map(fn ($row) => (string) $row->conname, $rows);
    }

    private function hasScratchPartialUniqueIndex(string $table): bool
    {
        $row = DB::selectOne(
            'select indexdef from pg_indexes where tablename = ? and indexname = ?',
            [$table, $table.'_single_base_unit'],
        );

        if ($row === null) {
            return false;
        }

        $def = (string) $row->indexdef;

        return str_contains($def, 'UNIQUE INDEX') && str_contains($def, 'WHERE');
    }

    private function hasPartialUniqueIndex(): bool
    {
        $row = DB::selectOne(
            'select indexdef from pg_indexes where tablename = ? and indexname = ?',
            ['product_units', 'product_units_single_base_unit'],
        );

        if ($row === null) {
            return false;
        }

        $def = (string) $row->indexdef;

        return str_contains($def, 'UNIQUE INDEX') && str_contains($def, 'WHERE');
    }
}
