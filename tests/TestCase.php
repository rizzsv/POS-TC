<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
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
}
