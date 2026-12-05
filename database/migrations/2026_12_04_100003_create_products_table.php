<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master produk (products).
 *
 * Keputusan Project Owner §B dan §C:
 * - Tanpa `deleted_at`: produk tidak memakai soft delete maupun archive.
 *   Penghapusan hanya untuk produk yang belum direferensikan transaksi,
 *   ditegakkan di lapisan service.
 * - Tanpa `brand_id`, `default_supplier_id`, `image_attachment_id`,
 *   `shelf_location`, `target_stock`, `is_sellable`.
 * - Status aktif/nonaktif lewat `is_active`; nonaktif bukan arsip.
 * - Harga disimpan pada `product_units`, bukan di sini.
 *
 * `base_unit_id` disimpan eksplisit agar produk selalu menunjuk satu
 * satuan dasar; `product_units.is_base_unit` menjaga sisi relasinya.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            return;
        }

        Schema::create('products', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('business_id');
            $table->uuid('category_id')->nullable();
            $table->uuid('base_unit_id');
            $table->string('sku', 80);
            $table->string('name', 200);
            $table->text('description')->nullable();
            $table->decimal('minimum_stock', 20, 6)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();

            $table->foreign('business_id')->references('id')->on('businesses');
            $table->foreign('category_id')->references('id')->on('categories');
            $table->foreign('base_unit_id')->references('id')->on('units');

            // SKU unik dalam satu business, bukan global.
            $table->unique(['business_id', 'sku']);
            $table->index('business_id');
            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('products');
    }
};
