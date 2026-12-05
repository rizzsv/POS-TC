<?php

namespace App\Services;

use App\Exceptions\DomainException;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pengelolaan role dan akses lokasi pengguna.
 *
 * Semua operasi tulis menuang ke dalam satu transaksi, memvalidasi business
 * scope, mencegah privilege escalation, dan menegakkan guard Owner terakhir.
 */
class UserAccessService
{
    public function __construct(
        private readonly OwnerGuard $ownerGuard,
        private readonly SessionRevocationService $revocation,
    ) {}

    /**
     * Sinkronkan role pengguna. Hanya role milik business pengguna yang diterima.
     *
     * @param  array<int, string>  $roleIds
     */
    public function syncRoles(User $actor, User $target, array $roleIds): void
    {
        if ($target->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        // Mengelola role adalah wewenang users.manage_access, bukan sekadar
        // users.create/users.update. Ditegakkan di service agar semua
        // pemanggil (store maupun access update) terlindungi.
        if (! $actor->hasPermission('users.manage_access')) {
            throw DomainException::privilegeEscalation();
        }

        DB::transaction(function () use ($actor, $target, $roleIds): void {
            $this->ownerGuard->lockBusiness($target->business_id);

            $roleIds = array_values(array_unique($roleIds));

            $roles = Role::query()
                ->where('business_id', $actor->business_id)
                ->whereIn('id', $roleIds)
                ->get();

            if ($roles->count() !== count($roleIds)) {
                throw DomainException::crossBusiness();
            }

            $this->assertNoEscalation($actor, $roles->toArray());

            $removingOwner = $target->hasRole(Role::OWNER, $target->business_id)
                && ! $roles->contains(fn (Role $r) => $r->name === Role::OWNER);

            if ($removingOwner) {
                $this->ownerGuard->assertOwnerRemainsAfterRemoval($target);
            }

            $sync = $roles->mapWithKeys(fn (Role $role) => [
                $role->id => [
                    'id' => (string) Str::orderedUuid(),
                    'assigned_by' => $actor->getKey(),
                    'created_at' => now(),
                ],
            ])->all();

            $target->roles()->sync($sync);

            // Session lama user ini tidak boleh tetap memakai hak akses lama.
            $this->revocation->revokeFor($target);
        });
    }

    /**
     * Sinkronkan akses lokasi pengguna. Lokasi wajib milik business yang sama.
     *
     * @param  array<int, string>  $locationIds
     * @param  array<int, string>  $actorLocationIds  ID lokasi yang dimiliki aktor,
     *                                                dihitung sekali oleh pemanggil.
     */
    public function syncLocationAccess(
        User $actor,
        User $target,
        array $locationIds,
        array $actorLocationIds,
    ): void {
        if ($target->business_id !== $actor->business_id) {
            throw DomainException::crossBusiness();
        }

        DB::transaction(function () use ($actor, $target, $locationIds, $actorLocationIds): void {
            $locationIds = array_values(array_unique($locationIds));

            $locations = Location::query()
                ->where('business_id', $actor->business_id)
                ->whereIn('id', $locationIds)
                ->pluck('id');

            if ($locations->count() !== count($locationIds)) {
                throw DomainException::crossBusiness();
            }

            // Pengguna tidak boleh memberikan akses ke lokasi yang ia sendiri tidak punya.
            if (! $actor->hasPermission('users.manage_access')) {
                throw DomainException::privilegeEscalation();
            }

            if (array_diff($locationIds, $actorLocationIds) !== []) {
                throw DomainException::privilegeEscalation();
            }

            $sync = $locations->mapWithKeys(fn (string $id) => [
                $id => [
                    'id' => (string) Str::orderedUuid(),
                    'granted_by' => $actor->getKey(),
                    'created_at' => now(),
                ],
            ])->all();

            $target->locations()->sync($sync);

            // Location access berubah: cabut session lama user terdampak.
            $this->revocation->revokeFor($target);
        });
    }

    /**
     * Pengguna tidak boleh memberikan role yang memuat permission di luar
     * permission yang ia miliki sendiri.
     *
     * @param  array<int, array<string, mixed>>  $roles
     */
    private function assertNoEscalation(User $actor, array $roles): void
    {
        $granted = Role::query()
            ->whereIn('id', array_column($roles, 'id'))
            ->with('permissions:id,code')
            ->get()
            ->flatMap(fn (Role $role) => $role->permissions->pluck('code'))
            ->unique();

        $owned = array_keys($actor->permissionMap());

        if (array_diff($granted->all(), $owned) !== []) {
            throw DomainException::privilegeEscalation();
        }
    }
}
