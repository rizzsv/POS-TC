<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Satu-satunya tempat aturan "Owner aktif terakhir" ditegakkan.
 *
 * Semua pemeriksaan dilakukan di dalam transaksi dengan row lock pada baris
 * business, sehingga dua request bersamaan tidak dapat sama-sama lolos.
 */
class OwnerGuard
{
    /**
     * Kunci baris business untuk sisa transaksi pemanggil.
     */
    public function lockBusiness(string $businessId): void
    {
        DB::table('businesses')->where('id', $businessId)->lockForUpdate()->first();
    }

    /**
     * Apakah user ini Owner aktif untuk business-nya.
     */
    public function isActiveOwner(User $user): bool
    {
        return $user->is_active
            && ! $user->trashed()
            && $user->hasRole(Role::OWNER, $user->business_id);
    }

    /**
     * Hitung Owner aktif lain pada business, selain user yang dikecualikan.
     * Pemanggil wajib sudah mengunci business.
     */
    public function countOtherActiveOwners(User $user): int
    {
        return User::query()
            ->where('business_id', $user->business_id)
            ->where('is_active', true)
            ->whereKeyNot($user->getKey())
            ->whereHas('roles', fn ($q) => $q
                ->where('roles.name', Role::OWNER)
                ->where('roles.business_id', $user->business_id)
            )
            ->count();
    }

    /**
     * Pastikan pelepasan status Owner dari user ini tidak menyisakan business
     * tanpa Owner aktif. Dipanggil saat deaktivasi, penghapusan, atau pencabutan role.
     */
    public function assertOwnerRemainsAfterRemoval(User $user): void
    {
        if (! $this->isActiveOwner($user)) {
            return;
        }

        $this->lockBusiness($user->business_id);

        if ($this->countOtherActiveOwners($user) === 0) {
            throw DomainException::lastOwner();
        }
    }
}
