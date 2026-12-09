<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Tests\Postgres\Concerns\TruncatesAppendOnlyTables;

abstract class TestCase extends BaseTestCase
{
    use TruncatesAppendOnlyTables;

    /**
     * Tidak ada tabel yang dikecualikan dari truncation.
     *
     * `stock_movements` menolak `UPDATE` dan `DELETE` (FT-07 I1), tetapi tidak
     * memblokir pembersihan database test: `DatabaseTruncation` menjalankan
     * `DROP TABLE ... CASCADE` lalu membuat ulang skema dari migration, dan
     * migration memasang kembali trigger append-only. Karena tabelnya dibuat
     * ulang dari sumber yang sama, tidak ada exclusion yang diperlukan.
     *
     * Detail lengkap ada di migration `..._enforce_stock_movements_append_only`.
     */

    /**
     * Isolasi environment test.
     *
     * Container menjalankan aplikasi dengan env sistem (APP_ENV=local,
     * DB_CONNECTION=pgsql). Tanpa paksaan eksplisit di sini, phpunit.xml
     * tidak menang dan test dapat menulis ke database development.
     * Nilai ini harus sama dengan phpunit.xml.
     *
     * @var array<string, string>
     */
    private const ENV = [
        'APP_ENV' => 'testing',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => ':memory:',
        'DB_URL' => '',
        'SESSION_DRIVER' => 'array',
        'CACHE_STORE' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'MAIL_MAILER' => 'array',
        'BCRYPT_ROUNDS' => '4',
    ];

    /**
     * Environment minimum yang wajib dipasang sebelum application dibuat.
     *
     * Subclass yang membutuhkan driver berbeda (mis. suite concurrency pada
     * PostgreSQL) menimpa method ini.
     *
     * Nama sengaja tidak diawali "test_" agar tidak dianggap method test
     * oleh PHPUnit maupun diubah casingnya oleh Pint.
     *
     * @return array<string, string>
     */
    protected function suiteEnvironment(): array
    {
        return self::ENV;
    }

    protected function setUp(): void
    {
        // Harus dipasang sebelum application dibuat agar LoadEnvironmentVariables
        // membaca nilai test, bukan env container.
        foreach ($this->suiteEnvironment() as $key => $value) {
            putenv("{$key}={$value}");
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }

        parent::setUp();
    }

    /**
     * Guard keselamatan database: dijalankan setelah konfigurasi aplikasi siap
     * namun SEBELUM trait RefreshDatabase / DatabaseTruncation menyentuh DB.
     */
    protected function setUpTraits(): array
    {
        $this->assertSafeTestDatabase();

        return parent::setUpTraits();
    }

    /**
     * Menolak semua database selain SQLite `:memory:` atau PostgreSQL
     * dengan nama berakhiran `_test`.
     */
    protected function assertSafeTestDatabase(?string $driver = null, ?string $database = null): void
    {
        $connection = (string) config('database.default', '');
        $resolvedDriver = $driver ?? (string) config("database.connections.{$connection}.driver", '');
        $resolvedDatabase = $database ?? (string) config("database.connections.{$connection}.database", '');

        $isSafeSqlite = $resolvedDriver === 'sqlite' && $resolvedDatabase === ':memory:';
        $isSafePostgres = $resolvedDriver === 'pgsql'
            && $resolvedDatabase !== ''
            && str_ends_with($resolvedDatabase, '_test');

        if (! $isSafeSqlite && ! $isSafePostgres) {
            throw new \RuntimeException(sprintf(
                'TEST DATABASE GUARD: menolak eksekusi tes pada driver=%s database=%s. '
                .'Hanya sqlite :memory: atau pgsql *_test yang diizinkan.',
                $resolvedDriver ?: '(kosong)',
                $resolvedDatabase ?: '(kosong)',
            ));
        }
    }
}
