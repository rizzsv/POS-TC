<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Relasi produk dan satuan (product_units) beserta harga per satuan.
 *
 * Keputusan Project Owner C1, C2, dan §E:
 * - `purchase_price` dan `sale_price` disimpan per satuan, sehingga satu
 *   produk dapat memiliki harga berbeda untuk PCS, PAK, DUS, dan lainnya.
 * - HPP tetap nilai terpisah; kolomnya tidak dibuat di FT-02.
 * - `conversion_factor` wajib bilangan bulat positif.
 * - Satuan dasar selalu bernilai 1.
 * - Tepat satu satuan dasar per produk, ditegakkan sejauh didukung
 *   database: partial unique index menjamin MAKSIMAL satu baris
 *   `is_base_unit` per produk. Batas MINIMAL satu menjadi tanggung jawab
 *   service yang membuat produk dan satuan dasarnya dalam satu transaksi.
 * - Tanpa `effective_from` / `effective_until`.
 *
 * Constraint PostgreSQL-specific hanya dipasang pada driver pgsql agar
 * migration tetap dapat dijalankan pada sqlite (suite test FT-01).
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang; constraint hanya
 * dipasang bila belum ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_units')) {
            Schema::create('product_units', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('product_id');
                $table->uuid('unit_id');
                $table->decimal('conversion_factor', 20, 6);
                $table->boolean('is_base_unit')->default(false);
                $table->boolean('allows_decimal')->default(false);
                $table->boolean('is_active')->default(true);
                $table->decimal('purchase_price', 20, 4)->default(0);
                $table->decimal('sale_price', 20, 4)->default(0);
                $table->timestampsTz();

                $table->foreign('product_id')->references('id')->on('products');
                $table->foreign('unit_id')->references('id')->on('units');

                $table->unique(['product_id', 'unit_id']);
                $table->index('unit_id');
            });
        }

        if (DB::getDriverName() === 'pgsql') {
            $this->addConstraintIfMissing(
                'product_units_conversion_factor_positive',
                'CHECK (conversion_factor > 0)'
            );

            $this->addConstraintIfMissing(
                'product_units_base_factor_is_one',
                'CHECK (is_base_unit = false OR conversion_factor = 1)'
            );

            $this->addConstraintIfMissing(
                'product_units_conversion_factor_integer',
                'CHECK (conversion_factor = trunc(conversion_factor))'
            );

            DB::statement(
                'CREATE UNIQUE INDEX IF NOT EXISTS product_units_single_base_unit '
                .'ON product_units (product_id) WHERE is_base_unit'
            );
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP INDEX IF EXISTS product_units_single_base_unit');

            foreach ([
                'product_units_base_factor_is_one',
                'product_units_conversion_factor_positive',
                'product_units_conversion_factor_integer',
            ] as $constraint) {
                DB::statement("ALTER TABLE product_units DROP CONSTRAINT IF EXISTS {$constraint}");
            }
        }

        Schema::dropIfExists('product_units');
    }

    private function addConstraintIfMissing(string $name, string $definition): void
    {
        $exists = DB::selectOne(
            'select 1 from pg_constraint where conname = ? and conrelid = ?::regclass',
            [$name, 'product_units'],
        );

        if ($exists !== null) {
            return;
        }

        DB::statement("ALTER TABLE product_units ADD CONSTRAINT {$name} {$definition}");
    }
};
