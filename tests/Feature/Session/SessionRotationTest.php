<?php

namespace Tests\Feature\Session;

use App\Http\Middleware\EnsureUserIsActive;
use App\Services\SessionRevocationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Session rotation dan revocation akibat perubahan hak akses.
 *
 * Semua pembuktian dilakukan melalui request autentikasi nyata, bukan
 * pemeriksaan pemanggilan method.
 */
class SessionRotationTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    /**
     * Login sebagai user dan kembalikan versi akses yang tercatat di session.
     */
    private function loginAs(string $email): int
    {
        $this->post('/login', ['email' => $email, 'password' => 'password'])
            ->assertRedirect();

        return (int) session(EnsureUserIsActive::VERSION_KEY);
    }

    public function test_session_id_changes_after_login(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->assertNotSame($before, session()->getId());
        $this->assertAuthenticated();
    }

    public function test_session_records_current_access_version_after_login(): void
    {
        $business = $this->makeBusiness();
        [$user] = $this->makeOwner($business);

        $version = $this->loginAs($user->email);

        $this->assertSame((int) $user->fresh()->access_version, $version);
    }

    public function test_admin_changing_other_user_role_revokes_that_users_session(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);

        $plainRole = $this->makeRole($business, 'Kasir', []);
        $victim = $this->makeUser($business, [$plainRole], [$location]);

        // Versi yang tercatat pada session victim saat login.
        $staleVersion = (int) $victim->access_version;

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);

        // Admin lain mengubah role victim.
        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}/access", [
            'role_ids' => [$viewRole->id],
        ])->assertRedirect();

        // Session lama victim masih membawa versi lama sehingga ditolak,
        // walaupun ia kini benar-benar punya users.view.
        $this->assertTrue($victim->fresh()->hasPermission('users.view'));

        $this->actingAs($victim->fresh())
            ->withSession([EnsureUserIsActive::VERSION_KEY => $staleVersion])
            ->get('/users')
            ->assertForbidden();
    }

    public function test_user_changing_own_role_revokes_own_session(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $before = (int) $owner->access_version;

        $this->actAsAuthenticated($owner)->put("/users/{$owner->id}/access", [
            'role_ids' => [$owner->roles()->first()->id],
        ])->assertRedirect();

        $after = (int) $owner->fresh()->access_version;

        $this->assertGreaterThan($before, $after);
    }

    public function test_location_access_change_revokes_session(): void
    {
        $business = $this->makeBusiness();
        $locationA = $this->makeLocation($business);
        $locationB = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$locationA, $locationB]);

        $victim = $this->makeUser($business, [], [$locationA]);
        $before = (int) $victim->access_version;

        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}/access", [
            'location_ids' => [$locationA->id, $locationB->id],
        ])->assertRedirect();

        $this->assertGreaterThan($before, (int) $victim->fresh()->access_version);
    }

    public function test_status_change_revokes_session(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);
        [$secondOwner] = $this->makeOwner($business, [$location]);

        // Bukan Owner, sehingga deaktivasi tidak melanggar guard Owner terakhir.
        $victim = $this->makeUser($business, [], [$location]);
        $before = (int) $victim->access_version;

        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}", [
            'name' => $victim->name,
            'email' => $victim->email,
            'is_active' => false,
        ])->assertRedirect();

        $this->assertFalse($victim->fresh()->is_active);
        $this->assertGreaterThan($before, (int) $victim->fresh()->access_version);
    }

    public function test_unchanged_status_does_not_raise_version(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);
        $victim = $this->makeUser($business, [], [$location]);

        $before = (int) $victim->access_version;

        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}", [
            'name' => $victim->name,
            'email' => $victim->email,
            'is_active' => true,
        ])->assertRedirect();

        // true -> true bukan perubahan hak akses; session tidak perlu dicabut.
        $this->assertSame($before, (int) $victim->fresh()->access_version);
    }

    public function test_reactivating_user_raises_version(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);

        $inactive = $this->makeUser($business, [], [$location], active: false);
        $before = (int) $inactive->access_version;

        $this->actAsAuthenticated($admin)->put("/users/{$inactive->id}", [
            'name' => $inactive->name,
            'email' => $inactive->email,
            'is_active' => true,
        ])->assertRedirect();

        $this->assertGreaterThan($before, (int) $inactive->fresh()->access_version);
    }

    public function test_stale_session_is_rejected_with_forbidden(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$user] = $this->makeOwner($business, [$location]);

        $this->actingAs($user)
            ->withSession([EnsureUserIsActive::VERSION_KEY => 999])
            ->get('/users')
            ->assertForbidden();
    }

    public function test_unaffected_user_session_keeps_working(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);
        [$bystander] = $this->makeOwner($business, [$location]);

        $victim = $this->makeUser($business, [], [$location]);

        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}/access", [
            'role_ids' => [],
        ]);

        // Pengguna lain tidak tersentuh dan session-nya masih sah.
        $this->actAsAuthenticated($bystander->fresh())
            ->get('/users')
            ->assertOk();
    }

    public function test_database_sessions_for_user_are_deleted_on_revocation(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);
        $victim = $this->makeUser($business, [], [$location]);

        // Simulasikan baris session driver database untuk victim.
        DB::table('sessions')->insert([
            'id' => Str::random(40),
            'user_id' => $victim->id,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'test',
            'payload' => base64_encode(serialize([])),
            'last_activity' => time(),
        ]);

        $this->assertSame(1, DB::table('sessions')->where('user_id', $victim->id)->count());

        app(SessionRevocationService::class)->revokeFor($victim);

        $this->assertSame(0, DB::table('sessions')->where('user_id', $victim->id)->count());
    }

    public function test_relogin_after_revocation_restores_access_with_new_rights(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$admin] = $this->makeOwner($business, [$location]);

        $plainRole = $this->makeRole($business, 'Kasir', []);
        $victim = $this->makeUser($business, [$plainRole], [$location]);

        $viewRole = $this->makeRole($business, 'Viewer', ['users.view']);
        $this->actAsAuthenticated($admin)->put("/users/{$victim->id}/access", [
            'role_ids' => [$viewRole->id],
        ])->assertRedirect();

        // Login ulang sebagai victim: versi baru direkam, akses baru berlaku.
        Auth::logout();
        $this->post('/login', [
            'email' => $victim->email,
            'password' => 'password',
        ])->assertRedirect();

        $this->get('/users')->assertOk();
    }
}
