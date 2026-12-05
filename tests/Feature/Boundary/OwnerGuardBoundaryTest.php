<?php

namespace Tests\Feature\Boundary;

use App\Exceptions\DomainException;
use App\Models\Role;
use App\Models\User;
use App\Services\OwnerGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Batas dan idempotency FT-01.
 *
 * CATATAN KETERBATASAN: suite ini berjalan pada SQLite in-memory
 * (phpunit.xml). SQLite tidak mendukung SELECT ... FOR UPDATE dan tidak
 * mengeksekusi dua transaksi paralel, sehingga test di bawah membuktikan
 * invarian dan idempotency secara sekuensial, BUKAN pembuktian race
 * condition nyata. Lihat laporan untuk detail.
 */
class OwnerGuardBoundaryTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_guard_rejects_removal_of_only_active_owner(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->expectException(DomainException::class);

        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($owner);
    }

    public function test_guard_allows_removal_when_second_owner_exists(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($ownerA);

        $this->assertTrue(app(OwnerGuard::class)->isActiveOwner($ownerB));
    }

    public function test_guard_treats_inactive_owner_as_not_counting(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $ownerB->forceFill(['is_active' => false])->save();

        $this->expectException(DomainException::class);

        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($ownerA);
    }

    public function test_guard_treats_soft_deleted_owner_as_not_counting(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $ownerB->delete();

        $this->expectException(DomainException::class);

        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($ownerA);
    }

    public function test_guard_does_not_apply_to_non_owner(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', []);
        $user = $this->makeUser($business, [$role]);

        // Tidak melempar meski tidak ada Owner lain.
        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($user);

        $this->assertTrue(true);
    }

    public function test_guard_is_scoped_per_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);
        $locationB = $this->makeLocation($businessB);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB, [$locationB]);

        // Owner di business lain tidak boleh dihitung sebagai penyeimbang.
        $this->expectException(DomainException::class);

        app(OwnerGuard::class)->assertOwnerRemainsAfterRemoval($ownerA);
    }

    public function test_repeated_deactivation_request_is_idempotent(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $payload = [
            'name' => $ownerA->name,
            'email' => $ownerA->email,
            'is_active' => false,
        ];

        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", $payload)->assertRedirect();
        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", $payload)->assertRedirect();

        $this->assertFalse($ownerA->fresh()->is_active);
        $this->assertSame(1, User::query()->whereKey($ownerA->id)->count());
    }

    public function test_repeated_role_sync_does_not_duplicate_pivot_rows(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);
        $target = $this->makeUser($business, [], [$location]);

        $payload = ['role_ids' => [$viewRole->id]];

        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", $payload)->assertRedirect();
        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", $payload)->assertRedirect();

        $this->assertSame(1, DB::table('user_roles')
            ->where('user_id', $target->id)
            ->where('role_id', $viewRole->id)
            ->count());
    }

    public function test_repeated_location_sync_does_not_duplicate_pivot_rows(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $target = $this->makeUser($business, [], [$location]);
        $payload = ['location_ids' => [$location->id]];

        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", $payload)->assertRedirect();
        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", $payload)->assertRedirect();

        $this->assertSame(1, DB::table('user_location_access')
            ->where('user_id', $target->id)
            ->where('location_id', $location->id)
            ->count());
    }

    public function test_actor_without_manage_access_cannot_assign_role_via_store(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        // Punya users.create tetapi TIDAK punya users.manage_access.
        $role = $this->makeRole($business, 'Creator', ['users.view', 'users.create']);
        $actor = $this->makeUser($business, [$role], [$location]);

        $this->actAsAuthenticated($actor)->post('/users', [
            'name' => 'Calon Owner',
            'email' => 'calon@example.test',
            'password' => 'password123',
            'role_ids' => [$role->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'calon@example.test']);
    }

    public function test_rejected_request_leaves_no_partial_state(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $forbidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);

        $this->actAsAuthenticated($owner)->post('/users', [
            'name' => 'Gagal',
            'email' => 'gagal@example.test',
            'password' => 'password123',
            'location_ids' => [$allowed->id, $forbidden->id],
        ])->assertForbidden();

        // Tidak ada user, role assignment, maupun akses lokasi yang tertinggal.
        $this->assertDatabaseMissing('users', ['email' => 'gagal@example.test']);
        $this->assertSame(0, User::query()->where('email', 'gagal@example.test')->count());
    }

    public function test_soft_deleted_owner_role_check_after_deletion(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($business, [$location]);

        $ownerB->delete();

        $this->assertTrue($ownerA->fresh()->hasRole(Role::OWNER, $business->id));
        $this->assertFalse(app(OwnerGuard::class)->isActiveOwner($ownerB->fresh()));
    }
}
