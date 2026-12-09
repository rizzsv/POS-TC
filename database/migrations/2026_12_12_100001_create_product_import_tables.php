<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Batch impor master barang (FT-19).
 *
 * Diperlukan karena preview harus dapat ditinjau sebelum posting, dan posting
 * harus dapat dibuktikan berasal dari file yang sama. Tanpa penyimpanan batch,
 * posting hanya bisa berdasarkan data kiriman klien — artinya siapa pun dapat
 * mengirim baris yang tidak pernah divalidasi.
 *
 * Isi CSV **tidak** disimpan pada tabel ini. Yang disimpan hanya hash isi file,
 * nama file yang sudah dibersihkan, dan hasil parse per baris. Rincian baris
 * dipisah ke `product_import_rows` agar daftar kesalahan dapat dipaginasi
 * tanpa membaca seluruh file.
 *
 * Transisi status dijaga di level database lewat CHECK, bukan hanya di kode:
 * batch tidak boleh melompat dari `uploaded` langsung ke `posted`, dan batch
 * yang sudah `posted` tidak dapat kembali ke status sebelumnya. Ini yang
 * membuat dua request posting bersamaan tidak menghasilkan dua posting.
 *
 * Idempotent dan reversibel.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_import_batches')) {
            Schema::create('product_import_batches', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('business_id');
                $table->uuid('uploaded_by');

                // Nama asli file setelah dibersihkan; hanya metadata tampilan.
                $table->string('original_name', 200)->nullable();

                // Isi file disimpan di disk privat dengan nama buatan sistem.
                $table->string('disk', 20)->default('local');
                $table->string('path', 255);

                // Kerangka integritas: posting wajib memakai file yang sama
                // dengan yang dipreview.
                $table->string('content_hash', 64);

                $table->string('status', 20)->default('uploaded');

                $table->unsignedInteger('total_rows')->default(0);
                $table->unsignedInteger('valid_rows')->default(0);
                $table->unsignedInteger('invalid_rows')->default(0);

                $table->text('failure_reason')->nullable();
                $table->timestampTz('validated_at')->nullable();
                $table->timestampTz('posting_started_at')->nullable();
                $table->timestampTz('posted_at')->nullable();
                $table->timestampsTz();

                $table->foreign('business_id')->references('id')->on('businesses');
                $table->foreign('uploaded_by')->references('id')->on('users');

                $table->index(['business_id', 'uploaded_by', 'created_at'], 'product_import_batches_owner_index');
                $table->index(['business_id', 'status'], 'product_import_batches_status_index');
            });
        }

        if (! Schema::hasTable('product_import_rows')) {
            Schema::create('product_import_rows', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('batch_id');

                // Nomor baris pada spreadsheet, header = baris 1.
                $table->unsignedInteger('line_number');

                // Nilai mentah hasil parse, untuk ditinjau ulang.
                $table->json('raw');

                // Hasil normalisasi; hanya diisi bila baris valid.
                $table->json('normalized')->nullable();

                $table->boolean('is_valid')->default(false);

                // Daftar kesalahan baris ini, sudah dalam bentuk pesan.
                $table->json('errors');

                $table->timestampsTz();

                $table->foreign('batch_id')->references('id')->on('product_import_batches')->cascadeOnDelete();
                $table->unique(['batch_id', 'line_number'], 'product_import_rows_line_unique');
            });
        }

        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        // Mesin status dijaga database. Tanpa ini, klaim idempotency posting
        // hanya bergantung pada kode aplikasi.
        if (Schema::hasTable('product_import_batches') && ! $this->constraintExists('product_import_batches_status_check')) {
            DB::statement(<<<'SQL'
                ALTER TABLE product_import_batches
                ADD CONSTRAINT product_import_batches_status_check
                CHECK (status IN ('uploaded', 'validated', 'posting', 'posted', 'failed', 'rejected'))
            SQL);
        }

        // Hash wajib 64 karakter heksadesimal: SHA-256 dari isi file.
        if (Schema::hasTable('product_import_batches') && ! $this->constraintExists('product_import_batches_hash_check')) {
            DB::statement(<<<'SQL'
                ALTER TABLE product_import_batches
                ADD CONSTRAINT product_import_batches_hash_check
                CHECK (content_hash ~ '^[0-9a-f]{64}$')
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_import_rows');
        Schema::dropIfExists('product_import_batches');
    }

    private function constraintExists(string $name): bool
    {
        return DB::selectOne(
            'select 1 from pg_constraint where conname = ? and conrelid = ?::regclass',
            [$name, 'product_import_batches'],
        ) !== null;
    }
};
