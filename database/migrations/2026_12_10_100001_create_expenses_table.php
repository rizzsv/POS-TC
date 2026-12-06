<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pengeluaran operasional yang sudah dibayar (FT-15).
 *
 * Handbook v2.0 §8: catat pengeluaran yang sudah dibayar — tidak ada biaya
 * belum dibayar, utang biaya, maupun approval. Satu biaya menghasilkan tepat
 * satu kas keluar pada ledger `cash_movements` yang sudah ada; tabel ini tidak
 * menyimpan saldo.
 *
 * Keputusan Project Owner (2026-12-09):
 * - Saldo akun boleh negatif; tidak ada validasi dana cukup. Konsisten FT-05.
 * - Tanggal pembayaran tidak boleh melewati hari ini; backdate diizinkan.
 *   Zona waktu mengikuti konfigurasi bisnis, bukan UTC.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expenses')) {
            return;
        }

        Schema::create('expenses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('expense_category_id');
            $table->uuid('account_id');

            // Nomor BY-YYYYMMDD-NNNN, unik per business.
            $table->string('document_number', 40);

            $table->date('paid_at');
            $table->decimal('amount', 20, 4);
            $table->text('description');

            $table->string('status', 20)->default('posted');

            // Idempotency: kunci unik per business, hash payload mencegah
            // kunci yang sama dipakai untuk biaya berbeda.
            $table->string('idempotency_key', 120);
            $table->string('payload_hash', 64);

            $table->uuid('created_by')->nullable();
            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('expense_category_id')->references('id')->on('expense_categories');
            $table->foreign('account_id')->references('id')->on('accounts');
            $table->foreign('created_by')->references('id')->on('users');

            $table->unique(['business_id', 'document_number'], 'expenses_number_unique');
            $table->unique(['business_id', 'idempotency_key'], 'expenses_idempotency_unique');
            $table->index(['business_id', 'paid_at'], 'expenses_date_index');
        });

        // Penomoran BY-YYYYMMDD-NNNN, terpisah dari nomor pembelian dan penjualan.
        if (! Schema::hasTable('expense_number_sequences')) {
            Schema::create('expense_number_sequences', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->date('sequence_date');
                $table->unsignedInteger('last_number')->default(0);
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->unique(['business_id', 'sequence_date'], 'expense_number_sequences_unique');
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Nominal wajib positif: arah pengeluaran sudah ditentukan oleh tabel.
        DB::statement(
            'ALTER TABLE expenses ADD CONSTRAINT expenses_amount_positive CHECK (amount > 0)'
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_number_sequences');
        Schema::dropIfExists('expenses');
    }
};
