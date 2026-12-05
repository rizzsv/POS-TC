<?php

namespace Tests\Feature\Isolation;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

class BusinessIsolationTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    public function test_user_cannot_see_users_from_other_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        $response = $this->actAsAuthenticated($ownerA)->get('/users');

        $response->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');
        $this->assertTrue($ids->contains($ownerA->id));
        $this->assertFalse($ids->contains($ownerB->id));
    }

    public function test_user_cannot_update_user_from_other_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        $this->actAsAuthenticated($ownerA)
            ->put("/users/{$ownerB->id}", [
                'name' => 'Dibajak',
                'email' => $ownerB->email,
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('users', ['name' => 'Dibajak']);
    }

    public function test_user_cannot_change_access_of_other_business_user(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB, $roleB] = $this->makeOwner($businessB);

        $this->actAsAuthenticated($ownerA)
            ->put("/users/{$ownerB->id}/access", ['role_ids' => [$roleB->id]])
            ->assertNotFound();
    }

    public function test_business_cannot_be_switched_by_manipulating_request(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        // Kirim business_id bisnis lain; harus diabaikan total.
        $this->actAsAuthenticated($ownerA)->post('/users', [
            'business_id' => $businessB->id,
            'name' => 'Penyusup',
            'email' => 'penyusup@example.test',
            'password' => 'password123',
        ])->assertRedirect();

        $this->assertDatabaseHas('users', [
            'email' => 'penyusup@example.test',
            'business_id' => $businessA->id,
        ]);
    }

    public function test_user_from_other_business_cannot_read_private_data(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        // ownerB membaca daftar: data ownerA tidak boleh muncul.
        $response = $this->actAsAuthenticated($ownerB)->get('/users')->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');

        $this->assertFalse($ids->contains($ownerA->id));

        // Dan ownerB tidak dapat menyentuh objek ownerA lewat ID.
        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", [
            'name' => 'Diretas',
            'email' => $ownerA->email,
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['name' => 'Diretas']);
    }
}
