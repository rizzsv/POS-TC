<?php

namespace Tests\Feature\Isolation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

class LocationIsolationTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_user_can_access_granted_location(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $this->assertContains($location->id, $owner->allowedLocationIds());
    }

    public function test_user_cannot_access_location_not_granted(): void
    {
        $business = $this->makeBusiness();
        $granted = $this->makeLocation($business);
        $other = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$granted]);

        $allowed = $owner->allowedLocationIds();

        $this->assertContains($granted->id, $allowed);
        $this->assertNotContains($other->id, $allowed);
    }

    public function test_user_cannot_access_location_of_other_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();

        $locationB = $this->makeLocation($businessB);
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);

        $this->assertNotContains($locationB->id, $ownerA->allowedLocationIds());
    }

    public function test_user_list_only_shows_allowed_locations(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $hidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);

        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();

        $locationIds = collect($response->viewData('page')['props']['locations'])->pluck('id');

        $this->assertTrue($locationIds->contains($allowed->id));
        $this->assertFalse($locationIds->contains($hidden->id));
    }

    public function test_location_id_manipulation_is_rejected(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $forbidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);

        $target = $this->makeUser($business, [], [$allowed]);

        $this->actAsAuthenticated($owner)->put("/users/{$target->id}/access", [
            'location_ids' => [$forbidden->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('user_location_access', [
            'user_id' => $target->id,
            'location_id' => $forbidden->id,
        ]);
    }

    public function test_write_operation_validates_location_scope(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $forbidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);

        $this->actAsAuthenticated($owner)->post('/users', [
            'name' => 'Pengguna Baru',
            'email' => 'baru@example.test',
            'password' => 'password123',
            'location_ids' => [$forbidden->id],
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'baru@example.test']);
    }

    public function test_location_from_other_business_is_rejected(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();

        $locationA = $this->makeLocation($businessA);
        $locationB = $this->makeLocation($businessB);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        $target = $this->makeUser($businessA, [], [$locationA]);

        $this->actAsAuthenticated($ownerA)->put("/users/{$target->id}/access", [
            'location_ids' => [$locationB->id],
        ])->assertNotFound();
    }

    public function test_user_without_location_access_still_appears_in_list(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$location]);
        $other = $this->makeUser($business, [], []);

        // Pengguna tanpa akses lokasi tetap milik business dan harus terlihat;
        // tanpa ini, pengguna yang baru dibuat tidak pernah muncul di daftar.
        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');

        $this->assertTrue($ids->contains($owner->id));
        $this->assertTrue($ids->contains($other->id));
    }

    public function test_user_in_foreign_location_stays_hidden(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $hidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);
        $outsider = $this->makeUser($business, [], [$hidden]);

        // Lokasi di luar akses aktor tetap menyembunyikan pengguna tersebut.
        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');

        $this->assertTrue($ids->contains($owner->id));
        $this->assertFalse($ids->contains($outsider->id));
    }
}
