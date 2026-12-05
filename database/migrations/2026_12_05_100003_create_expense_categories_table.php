<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master kategori biaya (FT-03).
 *
 * Struktur mengikuti ERD `expense_categories`: kode unik per business, nama,
 * deskripsi, penanda biaya operasional, dan status.
 *
 * `is_operating_expense` memisahkan biaya operasional dari pengeluaran
 * nonoperasional (modal, pengambilan pribadi) sesuai Handbook v2.0 §8.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('expense_categories')) {
            return;
        }

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 50);
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->boolean('is_operating_expense')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_categories');
    }
};
