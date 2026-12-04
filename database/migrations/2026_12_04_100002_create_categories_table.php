<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master kategori (categories).
 *
 * Keputusan Project Owner: kategori termasuk master data FT-02, tanpa
 * hierarki dan tanpa kode kategori. ERD mendefinisikan `parent_id` dan
 * `code`, namun keduanya tidak dipakai sesuai keputusan tersebut.
 *
 * Nama unik per business agar produk tidak memilih kategori ganda.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories')) {
            return;
        }

        Schema::create('categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('name', 120);
            $table->text('description')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'name']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('categories');
    }
};
