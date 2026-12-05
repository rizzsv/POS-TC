<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harga per satuan produk dan status aktif produk.
 *
 * Keputusan Project Owner C1 dan C3:
 * - Harga beli acuan dan harga jual aktif disimpan pada `product_units`,
 *   sehingga satu produk dapat memiliki harga berbeda per satuan.
 * - HPP adalah nilai terpisah dan tidak digantikan harga beli acuan;
 *   kolom HPP dimiliki FT-08 dan tidak dibuat di sini.
 * - Satu harga tetap per satuan; tanpa tier, diskon, atau histori harga.
 * - Produk memiliki status aktif/nonaktif. Nonaktif bukan arsip: histori
 *   tetap dapat dibaca dan baris tidak dihapus.
 *
 * Migration ini memisahkan perubahan skema dari pembuatan tabel agar
 * database yang sudah memuat tabel `products`/`product_units` dapat
 * diselaraskan tanpa membuat ulang tabel tersebut.
 *
 * Idempotent: kolom dan index yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('product_units')) {
            Schema::table('product_units', function (Blueprint $table) {
                if (! Schema::hasColumn('product_units', 'purchase_price')) {
                    $table->decimal('purchase_price', 20, 4)->default(0);
                }

                if (! Schema::hasColumn('product_units', 'sale_price')) {
                    $table->decimal('sale_price', 20, 4)->default(0);
                }
            });
        }

        if (Schema::hasTable('products') && ! Schema::hasColumn('products', 'is_active')) {
            Schema::table('products', function (Blueprint $table) {
                $table->boolean('is_active')->default(true);
                $table->index(['business_id', 'is_active']);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('products') && Schema::hasColumn('products', 'is_active')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropIndex(['business_id', 'is_active']);
                $table->dropColumn('is_active');
            });
        }

        if (Schema::hasTable('product_units')) {
            Schema::table('product_units', function (Blueprint $table) {
                if (Schema::hasColumn('product_units', 'purchase_price')) {
                    $table->dropColumn('purchase_price');
                }

                if (Schema::hasColumn('product_units', 'sale_price')) {
                    $table->dropColumn('sale_price');
                }
            });
        }
    }
};
