<?php

namespace Tests\Postgres\Concerns;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Memastikan ledger append-only tetap terlindungi setelah pembersihan test.
 *
 * `DatabaseTruncation` mengosongkan database test dengan
 * `TRUNCATE ... CASCADE`. Trigger `BEFORE UPDATE OR DELETE` pada
 * `stock_movements` tidak menghalangi TRUNCATE (lihat migration append-only
 * yang menjelaskan keputusan itu), tetapi trigger tersebut harus tetap aktif
 * setelah setiap pembersihan.
 *
 * Ketika trigger tidak sengaja mati, test append-only akan lulus secara palsu.
 * Karena itu status trigger diperiksa secara eksplisit di sini.
 *
 * Hanya berjalan pada PostgreSQL; suite SQLite memakai `:memory:`.
 */
trait TruncatesAppendOnlyTables
{
    protected function assertAppendOnlyRowTriggerActive(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        $exists = DB::selectOne(
            "select 1 from pg_trigger where tgrelid = 'stock_movements'::regclass
             and tgname = 'stock_movements_append_only_row'",
        );

        if ($exists === null) {
            throw new RuntimeException('Trigger append-only tidak terpasang pada stock_movements.');
        }

        $row = DB::selectOne(
            "select tgenabled from pg_trigger where tgrelid = 'stock_movements'::regclass
             and tgname = 'stock_movements_append_only_row'",
        );

        if ($row === null || $row->tgenabled !== 'O') {
            throw new RuntimeException('Trigger append-only tidak aktif; test I1 akan lulus palsu.');
        }
    }
}
