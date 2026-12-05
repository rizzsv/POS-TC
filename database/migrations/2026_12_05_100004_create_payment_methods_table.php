<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Master metode pembayaran (FT-03).
 *
 * Struktur mengikuti ERD `payment_methods`: kode unik per business, nama,
 * tipe metode, dan status.
 *
 * `opening_balance` pada ERD tidak dipakai: Handbook v2.0 §8 menetapkan saldo
 * kas/bank berasal dari saldo awal akun (`accounts`) plus mutasi transaksi,
 * bukan dari metode pembayaran. Menyimpan saldo di dua tempat akan membuat
 * dua sumber kebenaran yang bisa berselisih.
 *
 * ERD tidak mendefinisikan relasi metode pembayaran ke `accounts`; relasi
 * hanya ada di `payments.account_id` dan `cash_movements.account_id` yang
 * baru hidup bersama modul transaksi. Karena itu tidak dibuat di sini.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_methods')) {
            return;
        }

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 40);
            $table->string('name', 100);
            $table->string('method_type', 20);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'is_active']);
        });

        // Nilai `method_type` mengikuti Enum payment_method_type pada ERD.
        // SQLite tidak punya CHECK lewat ALTER, jadi aturan tetap dijaga
        // FormRequest pada semua driver dan CHECK dipasang di PostgreSQL.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                'ALTER TABLE payment_methods ADD CONSTRAINT payment_methods_method_type_check'
                ." CHECK (method_type IN ('cash', 'bank_transfer', 'qris_manual', 'other'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_methods');
    }
};
