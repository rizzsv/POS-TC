<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Halaman terautentikasi tidak boleh dapat dipulihkan dari cache browser.
 *
 * Regresi untuk temuan browser: tombol Back setelah logout sempat menampilkan
 * kembali halaman privat. Perbaikan: `Cache-Control: no-store` pada respons
 * terautentikasi.
 */
class AuthenticatedResponseCachingTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_authenticated_page_is_not_storable(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();

        $cacheControl = (string) $response->headers->get('Cache-Control');

        $this->assertStringContainsString('no-store', $cacheControl);
        $this->assertStringContainsString('no-cache', $cacheControl);
        $this->assertSame('no-cache', $response->headers->get('Pragma'));
    }

    public function test_public_login_page_keeps_normal_caching(): void
    {
        $response = $this->get('/login')->assertOk();

        $cacheControl = (string) $response->headers->get('Cache-Control');

        // Halaman publik tidak dipaksa no-store oleh middleware ini.
        $this->assertStringNotContainsString('no-store', $cacheControl);
    }

    public function test_forbidden_response_is_also_not_storable(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', []);
        $user = $this->makeUser($business, [$role]);

        $response = $this->actAsAuthenticated($user)->get('/users');

        $response->assertForbidden();
        $this->assertStringContainsString(
            'no-store',
            (string) $response->headers->get('Cache-Control'),
        );
    }
}
