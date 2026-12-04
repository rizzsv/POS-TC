<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Tolak NaN pada kolom numerik FT-02.
 *
 * PostgreSQL NUMERIC menerima `NaN` sebagai nilai sah, dan `NaN` lolos
 * perbandingan biasa (`conversion_factor > 0` bernilai benar untuk NaN pada
 * sebagian jalur, serta NaN tidak sama dengan dirinya sendiri). Akibatnya
 * `NaN` dapat tersimpan sebagai faktor konversi maupun `minimum_stock` dan
 * merusak seluruh perhitungan turunannya.
 *
 * `Infinity`/`-Infinity` sudah ditolak oleh skala `numeric(20,6)`, tetapi
 * `NaN` tidak — karena itu CHECK eksplisit dipasang di sini.
 *
 * Idempotent: constraint yang sudah ada tidak dipasang ulang.
 */
return new class extends Migration
{
    /** @var array<int, array{0: string, 1: string, 2: string}> */
    private const TARGETS = [
        ['product_units', 'product_units_conversion_factor_not_nan', 'conversion_factor'],
        ['product_units', 'product_units_purchase_price_not_nan', 'purchase_price'],
        ['product_units', 'product_units_sale_price_not_nan', 'sale_price'],
        ['products', 'products_minimum_stock_not_nan', 'minimum_stock'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TARGETS as [$table, $name, $column]) {
            if (! DB::getSchemaBuilder()->hasTable($table)) {
                continue;
            }

            $exists = DB::selectOne(
                'select 1 from pg_constraint where conname = ? and conrelid = ?::regclass',
                [$name, $table],
            );

            if ($exists !== null) {
                continue;
            }

            // PostgreSQL menganggap NaN = NaN bernilai BENAR, sehingga
            // `<> 'NaN'` bernilai FALSE untuk NaN dan akan meloloskan NaN.
            // `IS DISTINCT FROM` memberi hasil yang diinginkan: hanya NaN
            // yang diloloskan menjadi FALSE, semua angka lain TRUE.
            DB::statement(
                "ALTER TABLE {$table} ADD CONSTRAINT {$name}"
                ." CHECK ({$column} IS DISTINCT FROM 'NaN'::numeric)"
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        foreach (self::TARGETS as [$table, $name]) {
            DB::statement("ALTER TABLE {$table} DROP CONSTRAINT IF EXISTS {$name}");
        }
    }
};
