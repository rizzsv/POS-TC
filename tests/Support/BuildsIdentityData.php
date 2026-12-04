<?php

namespace Tests\Support;

use App\Http\Middleware\EnsureUserIsActive;
use App\Models\Business;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Helper penyiapan data FT-01. Hanya dipakai test.
 */
trait BuildsIdentityData
{
    protected function makeBusiness(?string $code = null): Business
    {
        return Business::factory()->create([
            'code' => $code ?? 'BIZ-'.Str::upper(Str::random(6)),
        ]);
    }

    protected function makeLocation(Business $business): Location
    {
        return Location::factory()->create(['business_id' => $business->id]);
    }

    /**
     * @param  array<int, string>  $codes
     */
    protected function makeRole(Business $business, string $name, array $codes = []): Role
    {
        $role = Role::query()->firstOrCreate(
            ['business_id' => $business->id, 'name' => $name],
            ['id' => (string) Str::orderedUuid()],
        );

        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => Str::before($code, '.'),
                    'description' => $code,
                ],
            );

            $role->permissions()->syncWithoutDetaching([
                $permission->id => [
                    'id' => (string) Str::orderedUuid(),
                    'created_at' => now(),
                ],
            ]);
        }

        return $role;
    }

    /**
     * @param  array<int, Role>  $roles
     * @param  array<int, Location>  $locations
     */
    protected function makeUser(
        Business $business,
        array $roles = [],
        array $locations = [],
        bool $active = true,
    ): User {
        $user = User::factory()->create([
            'business_id' => $business->id,
            'is_active' => $active,
        ]);

        foreach ($roles as $role) {
            $user->roles()->attach($role->id, [
                'id' => (string) Str::orderedUuid(),
                'created_at' => now(),
            ]);
        }

        foreach ($locations as $location) {
            $user->locations()->attach($location->id, [
                'id' => (string) Str::orderedUuid(),
                'created_at' => now(),
            ]);
        }

        return $user;
    }

    /**
     * Owner aktif dengan seluruh permission FT-01 dan akses semua lokasi.
     *
     * @param  array<int, Location>  $locations
     * @return array{0: User, 1: Role}
     */
    protected function makeOwner(Business $business, array $locations = []): array
    {
        $role = $this->makeRole($business, Role::OWNER, [
            'users.view',
            'users.create',
            'users.update',
            'users.manage_access',
        ]);

        return [$this->makeUser($business, [$role], $locations), $role];
    }

    /**
     * Bertindak sebagai pengguna dengan session yang sah.
     *
     * Middleware `active` menolak session tanpa versi hak akses, jadi setiap
     * request terautentikasi pada test harus membawa versi yang berlaku —
     * sama seperti hasil login sungguhan. Menggunakan `actingAs` mentah tanpa
     * ini akan ditolak 403 secara sengaja.
     */
    protected function actAsAuthenticated(User $user): self
    {
        return $this->actingAs($user)->withSession([
            EnsureUserIsActive::VERSION_KEY => (int) $user->access_version,
        ]);
    }
}
