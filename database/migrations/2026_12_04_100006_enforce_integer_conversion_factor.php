<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Faktor konversi wajib bilangan bulat positif.
 *
 * Keputusan Project Owner C2: 1, 6, 12, 24 sah; 0,5 / 1,5 / -1 / 0 tidak.
 *
 * Kolom tetap `numeric(20,6)` agar migration sebelumnya tidak diubah dan
 * penulisan pecahan tetap dapat dideteksi sebagai pelanggaran, bukan
 * dipotong diam-diam. Constraint ditegakkan pada PostgreSQL; service juga
 * menolak nilai non-integer sehingga klien mendapat pesan validasi, bukan
 * error database.
 *
 * Idempotent: constraint yang sudah ada tidak dipasang ulang.
 */
return new class extends Migration
{
    private const NAME = 'product_units_conversion_factor_integer';

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $exists = DB::selectOne(
            'select 1 from pg_constraint where conname = ? and conrelid = ?::regclass',
            [self::NAME, 'product_units'],
        );

        if ($exists !== null) {
            return;
        }

        // Nilai harus bilangan bulat: dipotong ke skala 0 menghasilkan angka
        // yang sama persis dengan nilai aslinya.
        DB::statement(
            'ALTER TABLE product_units ADD CONSTRAINT '.self::NAME
            .' CHECK (conversion_factor = trunc(conversion_factor))'
        );
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE product_units DROP CONSTRAINT IF EXISTS '.self::NAME);
    }
};
