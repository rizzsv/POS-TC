<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_login_page_is_accessible_for_guests(): void
    {
        $this->get('/login')->assertOk();
    }

    public function test_user_can_authenticate_with_valid_credentials(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $response = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $response->assertRedirect();
        $this->assertAuthenticatedAs($owner);
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_fails_with_unknown_email(): void
    {
        $this->post('/login', [
            'email' => 'nobody@example.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_authenticate(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);
        $owner->forceFill(['is_active' => false])->save();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_login_error_message_does_not_reveal_account_existence(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $wrongPassword = $this->post('/login', [
            'email' => $owner->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors('email');

        $unknownEmail = $this->post('/login', [
            'email' => 'nobody@example.test',
            'password' => 'password',
        ])->assertSessionHasErrors('email');

        $wrongMessage = $wrongPassword->getSession()->get('errors')->first('email');
        $unknownMessage = $unknownEmail->getSession()->get('errors')->first('email');

        $this->assertSame($wrongMessage, $unknownMessage);

        // Pesan tidak menyebut akun ada atau tidak.
        $this->assertStringNotContainsString('tidak terdaftar', mb_strtolower((string) $wrongMessage));
    }

    public function test_guest_cannot_access_protected_route(): void
    {
        $this->get('/users')->assertRedirect(route('login'));
    }

    public function test_user_can_logout(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->actAsAuthenticated($owner);

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_session_id_rotates_after_login(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->get('/login');
        $before = session()->getId();

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertNotSame($before, session()->getId());
    }

    public function test_session_is_invalidated_after_logout(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->actAsAuthenticated($owner);
        $this->get('/users')->assertOk();

        $this->post('/logout')->assertRedirect(route('login'));

        $this->assertGuest();
        $this->get('/users')->assertRedirect(route('login'));
    }

    public function test_inactive_user_with_live_session_is_blocked(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->actAsAuthenticated($owner);
        $this->get('/users')->assertOk();

        // Admin lain menonaktifkan akun saat sesi masih hidup.
        $owner->forceFill(['is_active' => false])->save();

        $this->get('/users')->assertForbidden();
        $this->assertGuest();
    }

    public function test_logout_does_not_affect_other_users_sessions(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);
        [$other] = $this->makeOwner($business);

        $this->actAsAuthenticated($owner)->post('/logout');

        $this->actAsAuthenticated($other)->get('/users')->assertOk();
    }

    public function test_login_records_last_login_at(): void
    {
        $business = $this->makeBusiness();
        [$owner] = $this->makeOwner($business);

        $this->assertNull($owner->last_login_at);

        $this->post('/login', [
            'email' => $owner->email,
            'password' => 'password',
        ]);

        $this->assertNotNull(User::query()->whereKey($owner->id)->first()->last_login_at);
    }

    public function test_login_redirects_user_with_dashboard_view_to_dashboard(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'OwnerDash', ['dashboard.view']);
        $user = $this->makeUser($business, [$role]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('dashboard.index'));
    }

    public function test_login_does_not_redirect_user_without_dashboard_view_to_dashboard(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'AdminUserOnly', ['users.view']);
        $user = $this->makeUser($business, [$role]);

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('users.index'));

        $this->get('/dashboard')->assertForbidden();
    }

    public function test_login_respects_intended_url_over_default_dashboard_redirect(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'OwnerFull', ['dashboard.view', 'users.view']);
        $user = $this->makeUser($business, [$role]);

        $this->get('/users')->assertRedirect(route('login'));

        $this->post('/login', [
            'email' => $user->email,
            'password' => 'password',
        ])->assertRedirect(route('users.index'));
    }

    public function test_authenticated_inertia_response_shares_minimal_auth_props_without_sensitive_fields(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'ViewerUsers', ['users.view']);
        $user = $this->makeUser($business, [$role]);
        $user->forceFill(['name' => 'Budi Viewer'])->save();

        $response = $this->actAsAuthenticated($user)->get('/users');

        $response->assertOk()->assertInertia(function (AssertableInertia $page): void {
            $page->where('auth.user', ['name' => 'Budi Viewer'])
                ->where('auth.permissions', ['users.view'])
                ->missing('auth.user.email')
                ->missing('auth.user.password_hash')
                ->missing('auth.user.business_id');
        });
    }
}
