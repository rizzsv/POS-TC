<?php

namespace Tests\Postgres;

use Illuminate\Support\Facades\Artisan;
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
        // Pastikan constraint kembali terpasang, apa pun hasil test.
        Artisan::call('migrate', ['--path' => self::MIGRATION_006, '--force' => true]);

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

    public function test_integer_constraint_can_be_rolled_back_and_reapplied(): void
    {
        $this->assertContains(self::INTEGER_CONSTRAINT, $this->constraintNames());

        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION_006, '--force' => true]);
        $this->assertNotContains(
            self::INTEGER_CONSTRAINT,
            $this->constraintNames(),
            'Rollback harus mencabut constraint faktor integer',
        );

        Artisan::call('migrate', ['--path' => self::MIGRATION_006, '--force' => true]);
        $this->assertContains(
            self::INTEGER_CONSTRAINT,
            $this->constraintNames(),
            'Migrate ulang harus memasang kembali constraint',
        );
    }

    public function test_rolled_back_migration_reports_pending_then_ran(): void
    {
        Artisan::call('migrate:rollback', ['--path' => self::MIGRATION_006, '--force' => true]);
        Artisan::call('migrate:status', ['--path' => self::MIGRATION_006]);
        $this->assertStringContainsString('Pending', Artisan::output());

        Artisan::call('migrate', ['--path' => self::MIGRATION_006, '--force' => true]);
        Artisan::call('migrate:status', ['--path' => self::MIGRATION_006]);
        $this->assertStringContainsString('Ran', Artisan::output());
    }

    /**
     * @return array<int, string>
     */
    private function constraintNames(): array
    {
        $rows = DB::select(
            'select conname from pg_constraint where conrelid = ?::regclass',
            ['product_units'],
        );

        return array_map(fn ($row) => (string) $row->conname, $rows);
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
