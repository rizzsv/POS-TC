<?php

namespace Tests\Postgres;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Pembuktian migration FT-02 dapat di-up, di-down, lalu di-up kembali
 * pada PostgreSQL.
 *
 * Test ini mengelola skemanya sendiri sehingga tidak memakai trait refresh
 * database: urutan up–down–up adalah subjek yang diuji.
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

    /**
     * Path migration FT-02, urut sesuai ketergantungan.
     *
     * @var array<int, string>
     */
    private const PATHS = [
        'database/migrations/2026_12_04_100001_create_units_table.php',
        'database/migrations/2026_12_04_100002_create_categories_table.php',
        'database/migrations/2026_12_04_100003_create_products_table.php',
        'database/migrations/2026_12_04_100004_create_product_units_table.php',
        'database/migrations/2026_12_04_100005_add_prices_and_status_to_products.php',
        'database/migrations/2026_12_04_100006_enforce_integer_conversion_factor.php',
    ];

    private const TABLES = ['units', 'categories', 'products', 'product_units'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('pgsql', DB::connection()->getDriverName());

        // Mulai dari kondisi bersih agar urutan up–down–up terukur.
        $this->rollback();
    }

    protected function tearDown(): void
    {
        $this->rollback();

        // Kembalikan skema FT-02 agar test lain pada suite ini menemukan
        // tabel yang mereka butuhkan. Rollback saja akan meninggalkan
        // database tanpa tabel FT-02.
        $this->migrateUp();

        parent::tearDown();
    }

    private function migrateUp(): void
    {
        foreach (self::PATHS as $path) {
            Artisan::call('migrate', ['--path' => $path, '--force' => true]);
        }
    }

    public function test_migration_runs_up_then_down_then_up_again(): void
    {
        // --- up ---
        Artisan::call('migrate', ['--path' => self::PATHS[0], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[1], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[2], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[3], '--force' => true]);

        foreach (self::TABLES as $table) {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table), "up: {$table} harus ada");
        }

        // Constraint pgsql terpasang pada up.
        $constraints = $this->constraintNames('product_units');
        $this->assertContains('product_units_conversion_factor_positive', $constraints);
        $this->assertContains('product_units_base_factor_is_one', $constraints);
        $this->assertTrue($this->hasPartialUniqueIndex('product_units', 'product_units_single_base_unit'));

        // --- down ---
        $this->rollback();

        foreach (self::TABLES as $table) {
            $this->assertFalse(DB::getSchemaBuilder()->hasTable($table), "down: {$table} harus hilang");
        }

        // --- up kembali ---
        Artisan::call('migrate', ['--path' => self::PATHS[0], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[1], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[2], '--force' => true]);
        Artisan::call('migrate', ['--path' => self::PATHS[3], '--force' => true]);

        foreach (self::TABLES as $table) {
            $this->assertTrue(DB::getSchemaBuilder()->hasTable($table), "up kedua: {$table} harus ada");
        }

        $this->assertTrue($this->hasPartialUniqueIndex('product_units', 'product_units_single_base_unit'));
    }

    private function rollback(): void
    {
        foreach (array_reverse(self::PATHS) as $path) {
            Artisan::call('migrate:rollback', ['--path' => $path, '--force' => true]);
        }
    }

    /**
     * @return array<int, string>
     */
    private function constraintNames(string $table): array
    {
        $rows = DB::select(
            'select conname from pg_constraint where conrelid = ?::regclass',
            [$table],
        );

        return array_map(fn ($row) => (string) $row->conname, $rows);
    }

    private function hasPartialUniqueIndex(string $table, string $indexName): bool
    {
        $row = DB::selectOne(
            'select indexdef from pg_indexes where tablename = ? and indexname = ?',
            [$table, $indexName],
        );

        if ($row === null) {
            return false;
        }

        $def = (string) $row->indexdef;

        return str_contains($def, 'UNIQUE INDEX') && str_contains($def, 'WHERE');
    }
}
