<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penjualan langsung POS (FT-10).
 *
 * Handbook v2.0 §7: kasir berizin langsung bertransaksi tanpa shift, tanpa
 * pelanggan, tanpa diskon. Pembayaran lunas saat checkout; pembayaran campuran
 * tunai/nontunai dicatat langsung tanpa antrean verifikasi.
 *
 * Satu baris `sales` mewakili satu kejadian bisnis lengkap: dokumen, item,
 * pembayaran, stok keluar, snapshot HPP, dan kas masuk — semuanya ditulis
 * dalam satu transaksi database.
 *
 * Snapshot disimpan pada item agar histori tetap benar walau master produk,
 * satuan, atau harga berubah kemudian.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales')) {
            Schema::create('sales', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->uuid('location_id');

                // Nomor SJ-YYYYMMDD-NNNN, unik per business.
                $table->string('document_number', 40);

                $table->date('transaction_date');

                // Uang.
                $table->decimal('gross_amount', 20, 4)->default(0);
                $table->decimal('total_amount', 20, 4)->default(0);
                $table->decimal('paid_amount', 20, 4)->default(0);
                $table->decimal('change_amount', 20, 4)->default(0);

                $table->string('status', 20)->default('posted');

                // Idempotency: kunci unik per business, payload hash mencegah
                // kunci yang sama dipakai untuk keranjang berbeda.
                $table->string('idempotency_key', 120);
                $table->string('payload_hash', 64);

                $table->uuid('created_by')->nullable();
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->foreign('location_id')->references('id')->on('locations');
                $table->foreign('created_by')->references('id')->on('users');

                $table->unique(['business_id', 'document_number'], 'sales_number_unique');
                $table->unique(['business_id', 'idempotency_key'], 'sales_idempotency_unique');
                $table->index(['business_id', 'transaction_date'], 'sales_date_index');
            });
        }

        if (! Schema::hasTable('sale_items')) {
            Schema::create('sale_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('sale_id');
                $table->uuid('product_id');
                $table->uuid('product_unit_id');

                // Snapshot agar histori tidak berubah saat master berubah.
                $table->string('product_name_snapshot', 200);
                $table->string('sku_snapshot', 100);
                $table->string('unit_name_snapshot', 80);

                $table->decimal('quantity', 20, 6);
                $table->decimal('conversion_factor_snapshot', 20, 6);
                $table->decimal('base_quantity', 20, 6);

                // Harga jual saat transaksi dan HPP saat transaksi diposting.
                $table->decimal('unit_price_snapshot', 20, 4);
                $table->decimal('line_total', 20, 4);
                $table->decimal('hpp_unit_cost_snapshot', 24, 8);
                $table->decimal('hpp_total_snapshot', 20, 4);

                $table->timestampsTz();

                $table->foreign('sale_id')->references('id')->on('sales')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('products');
                $table->foreign('product_unit_id')->references('id')->on('product_units');

                $table->index(['sale_id'], 'sale_items_sale_index');
                $table->index(['product_id'], 'sale_items_product_index');
            });
        }

        if (! Schema::hasTable('sale_payments')) {
            Schema::create('sale_payments', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('sale_id');
                $table->uuid('payment_method_id');
                $table->uuid('account_id');

                $table->decimal('amount', 20, 4);

                // Hanya tunai yang menghasilkan kembalian.
                $table->decimal('cash_received', 20, 4)->nullable();
                $table->decimal('change_amount', 20, 4)->default(0);

                $table->timestampsTz();

                $table->foreign('sale_id')->references('id')->on('sales')->cascadeOnDelete();
                $table->foreign('payment_method_id')->references('id')->on('payment_methods');
                $table->foreign('account_id')->references('id')->on('accounts');

                $table->index(['sale_id'], 'sale_payments_sale_index');
            });
        }

        // Penomoran SJ-YYYYMMDD-NNNN, terpisah dari nomor pembelian.
        if (! Schema::hasTable('sale_number_sequences')) {
            Schema::create('sale_number_sequences', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->date('sequence_date');
                $table->unsignedInteger('last_number')->default(0);
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->unique(['business_id', 'sequence_date'], 'sale_number_sequences_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_number_sequences');
        Schema::dropIfExists('sale_payments');
        Schema::dropIfExists('sale_items');
        Schema::dropIfExists('sales');
    }
};
