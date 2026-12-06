<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda versi hak akses per pengguna.
 *
 * Session menyimpan versi yang dilihat saat login/akses terakhir. Ketika
 * versi dinaikkan — karena role, location access, atau status aktif berubah —
 * seluruh session lama pengguna tersebut dianggap stale dan ditolak.
 *
 * Migration aditif: kolom NOT NULL dengan default, aman untuk data berjalan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedInteger('access_version')->default(1)->after('is_active');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('access_version');
        });
    }
};
