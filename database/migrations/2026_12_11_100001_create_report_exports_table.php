<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pelacakan berkas ekspor laporan (FT-18).
 *
 * Diperlukan karena berkas ekspor harus privat, hanya boleh diunduh pemohon,
 * dan kedaluwarsa. Tanpa tabel ini tidak ada tempat menyimpan pemilik berkas
 * maupun masa berlakunya, sehingga unduhan hanya bisa diamankan lewat nama
 * berkas acak — bukan otorisasi yang dapat dibuktikan.
 *
 * Tidak menyimpan data laporan: hanya rujukan berkas dan statusnya. Isi laporan
 * selalu dibaca ulang dari tabel transaksi saat berkas dibuat.
 *
 * Kolom sengaja minimal mengikuti arsitektur yang sudah ada (queue database),
 * bukan stack baru.
 *
 * Idempotent dan reversibel: tabel yang sudah ada tidak dibuat ulang, dan
 * `down()` hanya menghapus tabel ini.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_exports')) {
            return;
        }

        Schema::create('report_exports', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Pemohon. Satu-satunya pengguna yang boleh mengunduh berkas.
            $table->uuid('business_id');
            $table->uuid('requested_by');

            $table->string('report', 40);
            $table->string('format', 10);
            $table->string('status', 20)->default('queued');

            // Parameter filter yang dipakai saat berkas dibuat, agar isi berkas
            // dapat dipertanggungjawabkan terhadap permintaannya.
            $table->json('filters');

            // Rujukan berkas privat. Nama berkas berupa UUID acak, bukan
            // sesuatu yang dapat ditebak dari id/milik pengguna.
            $table->string('disk', 20)->default('local');
            $table->string('path', 255)->nullable();
            $table->string('original_name', 160)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->unsignedInteger('row_count')->nullable();

            $table->text('error')->nullable();

            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('requested_by')->references('id')->on('users');

            // Unduhan selalu mencari berdasarkan id + pemohon; indeks ini yang
            // membuat pemeriksaan kepemilikan tetap murah.
            $table->index(['requested_by', 'created_at'], 'report_exports_owner_index');
            $table->index(['business_id', 'report'], 'report_exports_business_index');
            $table->index(['status', 'expires_at'], 'report_exports_expiry_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('report_exports');
    }
};
