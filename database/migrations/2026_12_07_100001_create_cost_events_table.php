<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak perubahan HPP per mutasi stok (FT-08).
 *
 * Setiap mutasi yang mengubah nilai persediaan mencatat satu baris
 * `cost_events` berisi kondisi **sebelum** dan **sesudah**: kuantitas, nilai,
 * dan HPP berjalan. Dengan begitu perubahan HPP dapat ditelusuri tanpa
 * menghitung ulang histori, dan snapshot transaksi lama tetap utuh ketika
 * pembelian berikutnya mengubah HPP.
 *
 * Kolom mengikuti ERD `cost_events` dengan penyesuaian scope Handbook v2.0:
 *
 * - `reversal_of_movement_id` tidak dibuat: Handbook menghapus pembatalan /
 *   reversal sebagai fitur pengguna. Koreksi dicatat sebagai mutasi baru.
 * - `receipt_traces` tidak dibuat sama sekali: ERD-nya merujuk
 *   `goods_receipt_item_id`, `sale_item_id`, dan `purchase_return_item_id`
 *   yang baru ada bersama FT-05/FT-10. Membuatnya sekarang berarti membuat
 *   foreign key ke tabel yang tidak ada. Item ini DITUNDA.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cost_events')) {
            return;
        }

        Schema::create('cost_events', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('location_id');
            $table->uuid('product_id');

            // Satu cost event per mutasi stok; unik agar mutasi yang sama tidak
            // menghasilkan dua catatan biaya.
            $table->uuid('stock_movement_id');

            $table->string('event_type', 40);
            $table->string('source_reference', 100);

            // Kondisi sebelum mutasi.
            $table->decimal('quantity_before', 20, 6);
            $table->decimal('inventory_value_before', 20, 4);
            $table->decimal('average_cost_before', 24, 8);

            // Perubahan yang dicatat mutasi ini.
            $table->decimal('quantity_delta', 20, 6);
            $table->decimal('value_delta', 20, 4);

            // Kondisi sesudah mutasi.
            $table->decimal('quantity_after', 20, 6);
            $table->decimal('inventory_value_after', 20, 4);
            $table->decimal('unit_cost_snapshot', 24, 8);

            $table->date('physical_date');
            $table->timestampTz('posted_at');
            $table->uuid('created_by')->nullable();

            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('location_id')->references('id')->on('locations');
            $table->foreign('product_id')->references('id')->on('products');
            $table->foreign('stock_movement_id')->references('id')->on('stock_movements');
            $table->foreign('created_by')->references('id')->on('users');

            $table->unique('stock_movement_id', 'cost_events_movement_unique');
            $table->index(['business_id', 'location_id', 'product_id', 'posted_at'], 'cost_events_history_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // `cost_events` juga append-only: perubahan biaya harus tercatat sebagai
        // event baru, bukan menimpa event lama.
        if (DB::selectOne("select 1 from pg_proc where proname = 'cost_events_append_only'") === null) {
            DB::statement(<<<'SQL'
                CREATE FUNCTION cost_events_append_only() RETURNS trigger AS $$
                BEGIN
                    RAISE EXCEPTION 'cost_events bersifat append-only (FT-08): % ditolak', TG_OP
                        USING ERRCODE = 'restrict_violation';
                END;
                $$ LANGUAGE plpgsql;
            SQL);
        }

        if (! $this->triggerExists('cost_events_append_only_row')) {
            DB::statement(<<<'SQL'
                CREATE TRIGGER cost_events_append_only_row
                BEFORE UPDATE OR DELETE ON cost_events
                FOR EACH ROW EXECUTE FUNCTION cost_events_append_only();
            SQL);
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS cost_events_append_only_row ON cost_events');
            DB::statement('DROP FUNCTION IF EXISTS cost_events_append_only()');
        }

        Schema::dropIfExists('cost_events');
    }

    private function triggerExists(string $name): bool
    {
        return DB::selectOne(
            'select 1 from pg_trigger where tgname = ? and tgrelid = ?::regclass',
            [$name, 'cost_events'],
        ) !== null;
    }
};
