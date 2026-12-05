<?php

namespace App\Policies;

use App\Models\User;

/**
 * Otorisasi per objek untuk User.
 *
 * Middleware route hanya membuktikan bahwa pengguna punya permission jenis
 * aksi; policy ini membuktikan bahwa objek yang disentuh memang berada dalam
 * lingkup pengguna. Keduanya diperlukan untuk mencegah IDOR.
 *
 * Objek di luar business pengguna selalu menghasilkan penolakan, dan pemanggil
 * memetakannya ke 404 agar keberadaan objek lintas business tidak bocor.
 */
class UserPolicy
{
    /**
     * Melihat daftar pengguna dalam business.
     */
    public function viewAny(User $actor): bool
    {
        return $actor->hasAnyPermission([
            'users.view',
            'users.create',
            'users.update',
            'users.manage_access',
        ]);
    }

    /**
     * Melihat satu pengguna.
     */
    public function view(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.view')
            && $this->sameBusiness($actor, $target);
    }

    /**
     * Membuat pengguna baru di business sendiri.
     */
    public function create(User $actor): bool
    {
        return $actor->hasPermission('users.create');
    }

    /**
     * Memperbarui pengguna lain dalam business yang sama.
     */
    public function update(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.update')
            && $this->sameBusiness($actor, $target);
    }

    /**
     * Mengubah role dan akses lokasi pengguna lain.
     */
    public function manageAccess(User $actor, User $target): bool
    {
        return $actor->hasPermission('users.manage_access')
            && $this->sameBusiness($actor, $target);
    }

    private function sameBusiness(User $actor, User $target): bool
    {
        return $actor->business_id === $target->business_id;
    }
}
