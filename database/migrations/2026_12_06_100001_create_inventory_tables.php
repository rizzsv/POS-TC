<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger mutasi stok dan saldo persediaan (FT-07).
 *
 * Scope mengikuti Handbook v2.0 FT-07, yang memangkas fitur turunan ERD:
 * tidak ada karantina, reservasi, transfer, opname, adjustment, rekonsiliasi,
 * maupun reversal sebagai fitur pengguna. Karena itu:
 *
 * - `stock_status` tidak dipakai: hanya ada satu kelas stok.
 * - `reversal_of_movement_id` tidak dibuat. Koreksi kesalahan dicatat sebagai
 *   transaksi baru dari modul sumber, bukan lewat jalur reversal di ledger.
 * - `conversion_factor_snapshot` tidak dibuat: belum ada modul transaksi yang
 *   memposting dari satuan kemasan. Kolom itu ditambahkan bersama FT-05/FT-10
 *   ketika nilainya benar-benar diisi, bukan dikosongkan sekarang.
 *
 * `movement_type` tetap ada karena kartu stok wajib menampilkan jenis mutasi
 * (FR-INV-001) dan FT-05/FT-10 akan memakai kolom yang sama.
 *
 * Idempotent: tabel yang sudah ada tidak dibuat ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventory_balances')) {
            Schema::create('inventory_balances', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->uuid('location_id');
                $table->uuid('product_id');

                // Kuantitas selalu dalam satuan dasar, numeric(20,6) sesuai ERD.
                $table->decimal('quantity', 20, 6)->default(0);

                // Nilai persediaan sumber kebenaran valuasi, numeric(20,4).
                $table->decimal('inventory_value', 20, 4)->default(0);

                // HPP berjalan per unit, numeric(24,8).
                $table->decimal('average_unit_cost', 24, 8)->default(0);

                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->foreign('location_id')->references('id')->on('locations');
                $table->foreign('product_id')->references('id')->on('products');

                // Identitas saldo wajib tunggal (I6).
                $table->unique(['business_id', 'location_id', 'product_id'], 'inventory_balances_identity_unique');
                $table->index(['business_id', 'location_id']);
            });
        }

        if (! Schema::hasTable('stock_movements')) {
            Schema::create('stock_movements', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->uuid('location_id');
                $table->uuid('product_id');
                $table->string('movement_type', 30);

                // Qty bertanda dalam satuan dasar; nilai bertanda rupiah.
                $table->decimal('quantity_delta', 20, 6);
                $table->decimal('value_delta', 20, 4);

                // Saldo setelah mutasi, untuk kartu stok tanpa agregasi.
                $table->decimal('quantity_after', 20, 6);
                $table->decimal('inventory_value_after', 20, 4);
                $table->decimal('average_cost_after', 24, 8);

                $table->string('source_reference', 100);
                $table->date('physical_date');
                $table->timestampTz('posted_at');
                $table->uuid('created_by')->nullable();

                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->foreign('location_id')->references('id')->on('locations');
                $table->foreign('product_id')->references('id')->on('products');
                $table->foreign('created_by')->references('id')->on('users');

                $table->index(['business_id', 'location_id', 'product_id', 'posted_at'], 'stock_movements_card_index');
                $table->index(['business_id', 'location_id', 'movement_type'], 'stock_movements_type_index');
            });
        }

        // Saldo awal hanya melalui inisialisasi terkontrol dan wajib idempotent.
        if (! Schema::hasTable('inventory_idempotency_keys')) {
            Schema::create('inventory_idempotency_keys', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->string('scope', 40);
                $table->string('idempotency_key', 120);

                // Hash payload untuk mendeteksi kunci sama dengan isi berbeda.
                $table->string('payload_hash', 64);

                // Mutasi yang dihasilkan, dikembalikan saat kunci yang sama diulang.
                $table->json('result_movement_ids');

                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->unique(['business_id', 'scope', 'idempotency_key'], 'inventory_idempotency_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventory_idempotency_keys');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('inventory_balances');
    }
};
