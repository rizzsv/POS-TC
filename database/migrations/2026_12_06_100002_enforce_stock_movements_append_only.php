<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Menegakkan ledger append-only pada level database (FT-07 I1).
 *
 * Trigger `BEFORE UPDATE OR DELETE` menolak perubahan dan penghapusan baris
 * `stock_movements`. Ini bukan konvensi service: SQL langsung, tinker, maupun
 * bug Eloquent tetap ditolak database. Dibuktikan pada
 * `tests/Postgres/InventoryLedgerIntegrityTest.php`.
 *
 * **TRUNCATE sengaja tidak diproteksi.** Keterbatasan ini disengaja dan
 * diakui, bukan kelalaian:
 *
 * - `TRUNCATE` tidak memicu trigger baris, jadi diperlukan trigger statement
 *   terpisah.
 * - Laravel menjalankan pembersihan database test lewat
 *   `TRUNCATE ... CASCADE` di bawah `SET CONSTRAINTS ALL DEFERRED`, yang bukan
 *   `session_replication_role = replica`. Trigger TRUNCATE karena itu tetap
 *   menyala dan menggagalkan seluruh suite PostgreSQL, termasuk test yang
 *   tidak berhubungan dengan FT-07.
 * - Menonaktifkan trigger itu di sekitar truncation berarti mematikan
 *   proteksi pada satu-satunya jalur yang ingin ditutup, sehingga nilainya
 *   hanya kosmetik.
 *
 * Yang sesungguhnya melindungi data adalah kombinasi ini:
 * - `DELETE` dan `UPDATE` ditolak database (dibuktikan).
 * - Aplikasi tidak pernah memanggil `TRUNCATE`; tidak ada satu pun jalur kode
 *   yang melakukannya.
 * - `DROP TABLE` dan `TRUNCATE` memerlukan hak pemilik tabel, di luar hak
 *   role aplikasi.
 *
 * Pemilik tabel (`DROP TABLE`, `ALTER TABLE ... DISABLE TRIGGER`) tetap dapat
 * melewati trigger. Proteksi setara role aplikasi, bukan superuser, dan tidak
 * diklaim sebagai proteksi absolut.
 *
 * Hanya dipasang pada PostgreSQL; SQLite tidak dipakai untuk produksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        if (DB::selectOne("select 1 from pg_proc where proname = 'stock_movements_append_only'") === null) {
            DB::statement(<<<'SQL'
                CREATE FUNCTION stock_movements_append_only() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'stock_movements bersifat append-only (I1): % ditolak', TG_OP
                        USING ERRCODE = 'restrict_violation';
                END;
                $$ LANGUAGE plpgsql;
            SQL);
        }

        if (! $this->triggerExists('stock_movements_append_only_row')) {
            DB::statement(<<<'SQL'
                CREATE TRIGGER stock_movements_append_only_row
                BEFORE UPDATE OR DELETE ON stock_movements
                FOR EACH ROW EXECUTE FUNCTION stock_movements_append_only();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP TRIGGER IF EXISTS stock_movements_append_only_row ON stock_movements');
        DB::statement('DROP FUNCTION IF EXISTS stock_movements_append_only()');
    }

    private function triggerExists(string $name): bool
    {
        return DB::selectOne(
            'select 1 from pg_trigger where tgname = ? and tgrelid = ?::regclass',
            [$name, 'stock_movements'],
        ) !== null;
    }
};
