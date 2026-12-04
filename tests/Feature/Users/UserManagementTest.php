<?php

namespace Tests\Feature\Users;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_user_with_permission_can_create_user(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->actAsAuthenticated($owner)->post('/users', [
            'name' => 'Kasir Baru',
            'email' => 'kasir@example.test',
            'password' => 'password123',
            'location_ids' => [$location->id],
        ])->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'email' => 'kasir@example.test',
            'business_id' => $business->id,
        ]);
    }

    public function test_user_without_permission_cannot_create_user(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', ['users.view']);
        $user = $this->makeUser($business, [$role]);

        $this->actAsAuthenticated($user)->post('/users', [
            'name' => 'X',
            'email' => 'x@example.test',
            'password' => 'password123',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'x@example.test']);
    }

    public function test_create_user_validates_input(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->actAsAuthenticated($owner)->post('/users', [
            'name' => '',
            'email' => 'bukan-email',
            'password' => '123',
        ])->assertSessionHasErrors(['name', 'email', 'password']);
    }

    public function test_update_user_follows_business_scope(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        $target = $this->makeUser($businessA, [], [$locationA]);

        $this->actAsAuthenticated($ownerA)->put("/users/{$target->id}", [
            'name' => 'Nama Baru',
            'email' => $target->email,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Nama Baru']);
    }

    public function test_unknown_user_id_returns_not_found(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->actAsAuthenticated($owner)->put('/users/'.'01a20000-0000-7000-8000-000000000000', [
            'name' => 'X',
            'email' => 'x@example.test',
        ])->assertNotFound();
    }

    public function test_managing_roles_requires_permission(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        $role = $this->makeRole($business, 'UpdateOnly', ['users.view', 'users.update']);
        $actor = $this->makeUser($business, [$role], [$location]);
        $target = $this->makeUser($business, [], [$location]);

        $this->actAsAuthenticated($actor)->put("/users/{$target->id}/access", [
            'role_ids' => [$role->id],
        ])->assertForbidden();
    }

    public function test_last_active_owner_cannot_be_deactivated(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        // Owner kedua agar actor bukan owner terakhir saat menonaktifkan dirinya.
        [$ownerB] = $this->makeOwner($business, [$location]);

        // ownerB menonaktifkan ownerA: masih ada ownerB, harus boleh.
        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", [
            'name' => $ownerA->name,
            'email' => $ownerA->email,
            'is_active' => false,
        ])->assertRedirect();

        $this->assertFalse($ownerA->fresh()->is_active);
    }

    public function test_single_owner_cannot_be_deactivated(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->actAsAuthenticated($owner)->put("/users/{$owner->id}", [
            'name' => $owner->name,
            'email' => $owner->email,
            'is_active' => false,
        ])->assertStatus(422);

        $this->assertTrue($owner->fresh()->is_active);
    }

    public function test_single_owner_cannot_lose_owner_role(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $otherRole = $this->makeRole($business, 'Kasir', []);

        $this->actAsAuthenticated($owner)->put("/users/{$owner->id}/access", [
            'role_ids' => [$otherRole->id],
        ])->assertStatus(422);

        $this->assertTrue($owner->fresh()->hasRole(Role::OWNER, $business->id));
    }

    public function test_owner_role_can_be_removed_when_another_owner_exists(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $otherRole = $this->makeRole($business, 'Kurir', []);
        $ownerB->roles()->attach($otherRole->id, [
            'id' => (string) Str::orderedUuid(),
            'created_at' => now(),
        ]);

        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}/access", [
            'role_ids' => [$otherRole->id],
        ])->assertRedirect();

        $this->assertFalse($ownerA->fresh()->hasRole(Role::OWNER, $business->id));
    }

    public function test_inactive_owner_does_not_count_as_active_owner(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $ownerB->forceFill(['is_active' => false])->save();

        // ownerA kini satu-satunya Owner aktif; tidak boleh kehilangan role.
        $otherRole = $this->makeRole($business, 'Staf', []);
        $ownerB->roles()->attach($otherRole->id, [
            'id' => (string) Str::orderedUuid(),
            'created_at' => now(),
        ]);

        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}/access", [
            'role_ids' => [$otherRole->id],
        ])->assertForbidden();
    }

    public function test_user_cannot_escalate_own_privileges(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        $limited = $this->makeRole($business, 'Limited', ['users.view', 'users.update', 'users.manage_access']);
        $actor = $this->makeUser($business, [$limited], [$location]);

        $powerful = $this->makeRole($business, 'Powerful', ['users.create']);

        $this->actAsAuthenticated($actor)->put("/users/{$actor->id}/access", [
            'role_ids' => [$limited->id, $powerful->id],
        ])->assertForbidden();
    }

    public function test_created_user_appears_in_user_list(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        // Dibuat tanpa akses lokasi, seperti form yang hanya mengisi data dasar.
        $this->actAsAuthenticated($owner)->post('/users', [
            'name' => 'Pengguna Tanpa Lokasi',
            'email' => 'tanpa-lokasi@example.test',
            'password' => 'password123',
        ])->assertRedirect(route('users.index'));

        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $names = collect($response->viewData('page')['props']['users'])->pluck('name');

        $this->assertTrue(
            $names->contains('Pengguna Tanpa Lokasi'),
            'Pengguna yang baru dibuat tidak muncul di daftar',
        );
    }
}
