<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master pemasok (FT-03).
 *
 * Struktur mengikuti ERD `suppliers`: kode unik per business, kontak, alamat,
 * termin default, status, dan catatan.
 *
 * Handler v2.0 FT-03: "Data pemasok meliputi nama dan kontak." Kolom lain
 * tetap dibuat karena ERD mendefinisikannya dan Handbook tidak melarangnya.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('suppliers')) {
            return;
        }

        Schema::create('suppliers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->string('code', 50);
            $table->string('name', 180);
            $table->string('phone', 30)->nullable();
            $table->string('email', 190)->nullable();
            $table->text('address')->nullable();
            $table->integer('default_due_days')->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suppliers');
    }
};
