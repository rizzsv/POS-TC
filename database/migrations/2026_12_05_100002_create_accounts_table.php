<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master akun kas dan bank (FT-03).
 *
 * Struktur mengikuti ERD `accounts`: kode unik per business, nama, dan tipe
 * akun. ERD tidak mendefinisikan kolom saldo; saldo akun berasal dari mutasi
 * `cash_movements` yang baru ada bersama modul transaksi, jadi tidak dibuat
 * di sini (Handbook v2.0 §8: saldo berasal dari saldo awal + mutasi).
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('accounts')) {
            return;
        }

        Schema::create('accounts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 50);
            $table->string('name', 120);
            $table->string('account_type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'is_active']);
        });

        // Tipe akun dibatasi pada kas dan bank sesuai Handbook v2.0 FT-03.
        // CHECK constraint menjaga invariant di database, bukan hanya di form.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE accounts ADD CONSTRAINT accounts_account_type_check'
                ." CHECK (account_type IN ('cash', 'bank'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('accounts');
    }
};
