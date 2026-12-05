<?php

namespace Tests\Feature\Security;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Response tidak boleh membocorkan detail internal.
 *
 * Fokus: error authorization dan validasi tidak memuat SQL, stack trace,
 * password, atau token; dan penolakan lintas business tidak membedakan
 * "tidak ada" dari "bukan milik Anda".
 */
class ResponseLeakageTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_forbidden_response_does_not_expose_internal_details(): void
    {
        $business = $this->makeBusiness();
        $role = $this->makeRole($business, 'Kasir', []);
        $user = $this->makeUser($business, [$role]);

        $response = $this->actAsAuthenticated($user)->get('/users');

        $response->assertForbidden();

        // Response abort() tidak membawa session; cukup periksa body.
        $body = (string) $response->getContent();

        $this->assertStringNotContainsStringIgnoringCase('sqlstate', $body);
        $this->assertStringNotContainsStringIgnoringCase('select *', $body);
        $this->assertStringNotContainsStringIgnoringCase('vendor/laravel', $body);
        $this->assertStringNotContainsStringIgnoringCase('password_hash', $body);
    }

    public function test_cross_business_rejection_does_not_reveal_existence(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        $existingOther = $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", [
            'name' => 'X',
            'email' => $ownerA->email,
        ]);

        $missing = $this->actAsAuthenticated($ownerB)->put('/users/01a20000-0000-7000-8000-000000000000', [
            'name' => 'X',
            'email' => 'x@example.test',
        ]);

        // Kedua kasus harus tidak dapat dibedakan dari luar.
        $this->assertSame($missing->getStatusCode(), $existingOther->getStatusCode());
        $this->assertSame(404, $existingOther->getStatusCode());
    }

    public function test_json_authorization_error_has_no_stack_trace(): void
    {
        $business = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [$ownerA] = $this->makeOwner($business, [$location]);
        [$ownerB] = $this->makeOwner($businessB);

        $response = $this->actAsAuthenticated($ownerB)
            ->withHeaders(['Accept' => 'application/json'])
            ->put("/users/{$ownerA->id}/access", ['role_ids' => []]);

        $response->assertNotFound();

        $payload = (string) $response->getContent();

        $this->assertStringNotContainsStringIgnoringCase('exception', $payload);
        $this->assertStringNotContainsStringIgnoringCase('trace', $payload);
        $this->assertStringNotContainsStringIgnoringCase('vendor', $payload);
    }

    public function test_validation_error_does_not_echo_password(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $response = $this->actAsAuthenticated($owner)->post('/users', [
            'name' => '',
            'email' => 'bukan-email',
            'password' => 'pendek',
        ]);

        $response->assertSessionHasErrors(['name', 'email', 'password']);

        $serialized = json_encode($response->getSession()->all());

        $this->assertStringNotContainsString('pendek', (string) $serialized);
    }
}
