<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen pembelian satu langkah (FT-05).
 *
 * Handbook v2.0 §5 menetapkan satu input pembelian yang sekaligus menjadi
 * barang masuk, perubahan HPP, dan kas keluar. Tidak ada PO, dokumen
 * penerimaan terpisah, invoice pemasok, utang, approval, maupun pembayaran
 * pemasok terpisah — karena itu struktur ini sengaja kecil.
 *
 * Kolom header mengikuti keputusan Project Owner (2026-12-07). `gross_amount`
 * adalah subtotal barang sebelum ongkir; `shipping_cost` ongkir yang
 * dialokasikan; `total_amount` nilai perolehan yang dibayar sekaligus menjadi
 * kas keluar.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('purchase_documents')) {
            Schema::create('purchase_documents', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->uuid('location_id');
                $table->uuid('supplier_id');
                $table->uuid('account_id');

                // Nomor PB-YYYYMMDD-NNNN, unik per business.
                $table->string('document_number', 40);

                // Tanggal transaksi (bukan tanggal input): dipakai untuk urutan nomor.
                $table->date('transaction_date');

                $table->decimal('gross_amount', 20, 4)->default(0);
                $table->decimal('shipping_cost', 20, 4)->default(0);
                $table->decimal('total_amount', 20, 4)->default(0);
                $table->text('notes')->nullable();

                $table->string('status', 20)->default('posted');

                // Kunci idempotency request; unik per business agar pengiriman
                // ulang tidak menghasilkan pembelian kedua.
                $table->string('idempotency_key', 120)->nullable();
                $table->string('payload_hash', 64)->nullable();

                $table->uuid('created_by')->nullable();
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->foreign('location_id')->references('id')->on('locations');
                $table->foreign('supplier_id')->references('id')->on('suppliers');
                $table->foreign('account_id')->references('id')->on('accounts');
                $table->foreign('created_by')->references('id')->on('users');

                $table->unique(['business_id', 'document_number'], 'purchase_documents_number_unique');
                $table->unique(['business_id', 'idempotency_key'], 'purchase_documents_idempotency_unique');
                $table->index(['business_id', 'transaction_date'], 'purchase_documents_date_index');
            });
        }

        if (! Schema::hasTable('purchase_items')) {
            Schema::create('purchase_items', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('purchase_document_id');
                $table->uuid('product_id');
                $table->uuid('product_unit_id');

                // Snapshot agar histori tetap terbaca walau master berubah.
                $table->string('product_name_snapshot', 200);
                $table->string('sku_snapshot', 100);
                $table->string('unit_name_snapshot', 80);

                // Kuantitas pada satuan pembelian dan hasil konversinya.
                $table->decimal('quantity', 20, 6);
                $table->decimal('conversion_factor_snapshot', 20, 6);
                $table->decimal('base_quantity', 20, 6);

                // Harga beli aktual per satuan pembelian.
                $table->decimal('unit_price', 20, 4);

                // Nilai perolehan baris = harga beli + alokasi ongkir.
                $table->decimal('line_value', 20, 4);
                $table->decimal('allocated_shipping_cost', 20, 4)->default(0);
                $table->decimal('acquisition_value', 20, 4);

                // HPP setelah mutasi, untuk pembacaan laporan tanpa hitung ulang.
                $table->decimal('average_cost_after', 24, 8)->default(0);

                $table->timestampsTz();

                $table->foreign('purchase_document_id')->references('id')->on('purchase_documents')->cascadeOnDelete();
                $table->foreign('product_id')->references('id')->on('products');
                $table->foreign('product_unit_id')->references('id')->on('product_units');

                $table->index(['purchase_document_id'], 'purchase_items_document_index');
                $table->index(['product_id'], 'purchase_items_product_index');
            });
        }

        // Penomoran PB-YYYYMMDD-NNNN.
        //
        // Urutan diambil dari counter per business per tanggal, bukan MAX()+1:
        // MAX() pada dokumen akan memberi nomor yang sama ketika dua permintaan
        // berjalan bersamaan, dan nomor yang sudah terbit tidak boleh dipakai
        // ulang walau dokumennya kemudian dihapus.
        if (! Schema::hasTable('purchase_number_sequences')) {
            Schema::create('purchase_number_sequences', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->date('sequence_date');
                $table->unsignedInteger('last_number')->default(0);
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->unique(['business_id', 'sequence_date'], 'purchase_number_sequences_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_number_sequences');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchase_documents');
    }
};
