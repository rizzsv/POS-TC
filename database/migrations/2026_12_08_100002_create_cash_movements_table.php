<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger mutasi kas/bank (fondasi minimal untuk FT-05).
 *
 * Project Owner mengizinkan fondasi kas secukupnya agar pembelian dapat
 * mencatat pengeluaran secara atomik, tanpa membangun FT-15 (halaman biaya,
 * transfer antar akun, rekonsiliasi).
 *
 * Aturan yang ditetapkan Owner (2026-12-07):
 *
 * - Saldo awal adalah mutasi masuk: `direction = inbound`,
 *   `source_type = opening_balance`, `source_id = null`.
 * - Pembayaran pembelian adalah mutasi keluar: `direction = outbound`,
 *   `source_type = purchase`, `source_id` = id dokumen pembelian.
 * - Saldo akun **diturunkan** dari ledger ini; tidak ada kolom saldo di
 *   `accounts` dan tidak ada sumber saldo kedua.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('cash_movements')) {
            return;
        }

        Schema::create('cash_movements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('account_id');

            $table->string('direction', 10);
            $table->decimal('amount', 20, 4);

            $table->string('source_type', 40);

            // Null hanya untuk saldo awal; mutasi lain wajib menunjuk dokumen.
            $table->uuid('source_id')->nullable();

            $table->date('occurred_at');
            $table->text('notes')->nullable();
            $table->uuid('created_by')->nullable();
            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('account_id')->references('id')->on('accounts');
            $table->foreign('created_by')->references('id')->on('users');

            $table->index(['business_id', 'account_id', 'occurred_at'], 'cash_movements_account_index');
        });

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Arah mutasi dibatasi pada masuk dan keluar.
        DB::statement(
            'ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_direction_check'
            ." CHECK (direction IN ('inbound', 'outbound'))"
        );

        // Nominal selalu positif; arah menentukan tandanya. Nominal nol tidak
        // menghasilkan mutasi yang berarti.
        DB::statement(
            'ALTER TABLE cash_movements ADD CONSTRAINT cash_movements_amount_positive'
            .' CHECK (amount > 0)'
        );

        // Satu dokumen sumber hanya boleh menghasilkan satu mutasi kas. Ini yang
        // mencegah pembelian mencatat pengeluaran dua kali walau terjadi retry.
        // Saldo awal (`source_id` null) dikecualikan karena beberapa akun sah
        // memiliki saldo awal masing-masing.
        DB::statement(
            'CREATE UNIQUE INDEX cash_movements_source_unique
             ON cash_movements (business_id, account_id, source_type, source_id)
             WHERE source_id IS NOT NULL'
        );

        // Append-only: koreksi dicatat sebagai mutasi baru, bukan menimpa.
        DB::statement(<<<'SQL'
            CREATE OR REPLACE FUNCTION cash_movements_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'cash_movements bersifat append-only: % ditolak', TG_OP
                    USING ERRCODE = 'restrict_violation';
            END;
            $$ LANGUAGE plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            CREATE TRIGGER cash_movements_append_only_row
            BEFORE UPDATE OR DELETE ON cash_movements
            FOR EACH ROW EXECUTE FUNCTION cash_movements_append_only();
        SQL);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('DROP TRIGGER IF EXISTS cash_movements_append_only_row ON cash_movements');
            DB::statement('DROP FUNCTION IF EXISTS cash_movements_append_only()');
        }

        Schema::dropIfExists('cash_movements');
    }
};
