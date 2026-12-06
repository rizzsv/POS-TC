<?php

namespace Tests\Feature\Rbac;

use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

class PermissionTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_user_with_permission_can_open_user_list(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->actAsAuthenticated($owner)->get('/users')->assertOk();
    }

    public function test_user_without_permission_receives_403(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', []);
        $user = $this->makeUser($business, [$role]);

        $this->actAsAuthenticated($user)->get('/users')->assertForbidden();
    }

    public function test_user_with_multiple_roles_gets_union_of_permissions(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);
        $createRole = $this->makeRole($business, 'Creator', ['users.create']);
        $user = $this->makeUser($business, [$viewRole, $createRole], [$location]);

        $map = $user->permissionMap();

        $this->assertTrue(isset($map['users.view']));
        $this->assertTrue(isset($map['users.create']));
        $this->assertFalse(isset($map['users.manage_access']));
    }

    public function test_changing_roles_changes_authorization(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $role = $this->makeRole($business, 'Staf', []);
        $target = $this->makeUser($business, [$role], [$location]);

        // Tanpa permission: 403.
        $this->actAsAuthenticated($target)->get('/users')->assertForbidden();

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);
        $target->roles()->sync([
            $viewRole->id => ['id' => (string) Str::orderedUuid(), 'created_at' => now()],
        ]);

        // Setelah role diganti, otorisasi mengikuti tanpa cache stale.
        $this->actAsAuthenticated($target->fresh())->get('/users')->assertOk();
    }

    public function test_route_protection_cannot_be_bypassed_by_direct_post(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', []);
        $user = $this->makeUser($business, [$role]);

        $this->actAsAuthenticated($user)->post('/users', [
            'name' => 'Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
    }

    public function test_permissions_do_not_leak_between_users(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [, $ownerRole] = $this->makeOwner($business, [$location]);
        $plainRole = $this->makeRole($business, 'Kasir', []);
        $plain = $this->makeUser($business, [$plainRole]);

        $this->assertFalse(isset($plain->permissionMap()['users.create']));
        $this->assertTrue(isset($ownerRole->permissions->firstWhere('code', 'users.create')?->code));
    }

    public function test_actor_cannot_grant_role_with_permissions_they_lack(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        $limitedRole = $this->makeRole($business, 'Limited', ['users.view', 'users.manage_access']);
        $actor = $this->makeUser($business, [$limitedRole], [$location]);

        $powerfulRole = $this->makeRole($business, 'Powerful', ['users.create', 'users.update']);
        $target = $this->makeUser($business, [], [$location]);

        $this->actAsAuthenticated($actor)->put("/users/{$target->id}/access", [
            'role_ids' => [$powerfulRole->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('user_roles', [
            'user_id' => $target->id,
            'role_id' => $powerfulRole->id,
        ]);
    }

    public function test_actor_can_grant_role_within_own_permissions(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);
        $target = $this->makeUser($business, [], [$location]);

        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", [
            'role_ids' => [$viewRole->id],
        ])->assertRedirect();

        $this->assertDatabaseHas('user_roles', [
            'user_id' => $target->id,
            'role_id' => $viewRole->id,
        ]);
    }
}
