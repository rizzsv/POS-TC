<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pencabutan session pengguna terdampak perubahan hak akses.
 *
 * Dua mekanisme dipakai bersama, karena keduanya menutup celah berbeda:
 *
 * 1. `access_version` dinaikkan pada `users`. Setiap session menyimpan versi
 *    yang berlaku saat autentikasi. Versi yang tidak cocok menandakan session
 *    stale, sehingga ditolak walau barisnya masih ada (mis. driver array pada
 *    test, atau session yang belum tersentuh saat ini).
 *
 * 2. Baris `sessions` milik pengguna dihapus untuk driver database, agar
 *    token lama benar-benar tidak dapat dipakai memulai request baru.
 *
 * Keduanya dijalankan dalam transaksi pemanggil agar perubahan hak akses dan
 * pencabutan session tidak pernah terpisah.
 */
class SessionRevocationService
{
    /**
     * Naikkan versi akses dan hapus session milik pengguna.
     */
    public function revokeFor(User $user): void
    {
        $user->forceFill([
            'access_version' => (int) $user->access_version + 1,
        ])->save();

        $this->deleteSessionsFor($user);
    }

    /**
     * Hapus baris session milik pengguna.
     *
     * Dijalankan bila tabel `sessions` tersedia, terlepas dari driver aktif:
     * pada driver database ini pencabutan nyata, pada driver lain baris yang
     * tersisa tidak dipakai tetapi tetap harus dibersihkan agar tidak bocor.
     */
    public function deleteSessionsFor(User $user): void
    {
        if (! Schema::hasTable('sessions')) {
            return;
        }

        DB::table('sessions')->where('user_id', $user->getKey())->delete();
    }

    /**
     * Apakah session milik pengguna ini masih berlaku.
     */
    public function isVersionCurrent(User $user, int|string|null $sessionVersion): bool
    {
        if ($sessionVersion === null) {
            return false;
        }

        return (int) $sessionVersion === (int) $user->access_version;
    }
}
