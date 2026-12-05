<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master satuan (units).
 *
 * Struktur mengikuti ERD: id, business_id, code, name, allows_decimal.
 * Handbook v2.0 FT-02: "Satu satuan dasar dan satuan kemasan yang diperlukan."
 *
 * Kode satuan unik per business, bukan global.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang. Kondisi ini terjadi
 * ketika database sudah memuat skema FT-02 dari penerapan sebelumnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('units')) {
            return;
        }

        Schema::create('units', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 30);
            $table->string('name', 80);
            $table->boolean('allows_decimal')->default(false);
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index('business_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
