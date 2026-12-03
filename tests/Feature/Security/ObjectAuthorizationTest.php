<?php

namespace Tests\Feature\Security;

use App\Models\Location;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\BuildsIdentityData;
use Tests\TestCase;

/**
 * Object-level authorization dan location access per request.
 *
 * Setiap penolakan lintas business dipetakan ke 404 (bukan 403) sesuai
 * kebijakan aplikasi agar keberadaan objek tidak bocor.
 */
class ObjectAuthorizationTest extends TestCase
{
    use BuildsIdentityData, RefreshDatabase;

    private function countLocationAccessQueries(): int
    {
        $count = 0;

        DB::listen(function ($query) use (&$count): void {
            if (str_contains($query->sql, 'user_location_access')) {
                $count++;
            }
        });

        return $count;
    }

    public function test_cannot_read_object_from_other_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        $response = $this->actAsAuthenticated($ownerB)->get('/users')->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');

        $this->assertFalse($ids->contains($ownerA->id), 'Objek business lain terlihat');
    }

    public function test_cannot_update_object_from_other_business(): void
    {
        $businessA = $this->makeBusiness();
        $businessB = $this->makeBusiness();
        $locationA = $this->makeLocation($businessA);

        [$ownerA] = $this->makeOwner($businessA, [$locationA]);
        [$ownerB] = $this->makeOwner($businessB);

        $this->actAsAuthenticated($ownerB)->put("/users/{$ownerA->id}", [
            'name' => 'Diretas',
            'email' => $ownerA->email,
        ])->assertNotFound();

        $this->assertDatabaseMissing('users', ['name' => 'Diretas']);
    }

    public function test_cannot_read_object_in_disallowed_location(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $hidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);
        $hiddenUser = $this->makeUser($business, [], [$hidden]);

        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $ids = collect($response->viewData('page')['props']['users'])->pluck('id');

        $this->assertTrue($ids->contains($owner->id), 'Objek yang diizinkan tidak muncul');
        $this->assertFalse($ids->contains($hiddenUser->id), 'Objek lokasi terlarang muncul');
    }

    public function test_cannot_update_object_in_disallowed_location(): void
    {
        $business = $this->makeBusiness();
        $allowed = $this->makeLocation($business);
        $hidden = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$allowed]);
        // Target tidak punya akses lokasi apa pun sejak awal.
        $hiddenUser = $this->makeUser($business, [], []);

        $this->assertDatabaseMissing('user_location_access', [
            'user_id' => $hiddenUser->id,
        ]);

        // Berada di business yang sama, tetapi lokasinya di luar akses aktor.
        $this->actAsAuthenticated($owner)->put("/users/{$hiddenUser->id}/access", [
            'location_ids' => [$hidden->id],
        ])->assertForbidden();

        // Penolakan tidak boleh menghasilkan efek samping apa pun.
        $this->assertDatabaseMissing('user_location_access', [
            'user_id' => $hiddenUser->id,
        ]);
    }

    public function test_allowed_object_access_succeeds(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$location]);
        $target = $this->makeUser($business, [], [$location]);

        $this->actAsAuthenticated($owner)->put("/users/{$target->id}", [
            'name' => 'Nama Sah',
            'email' => $target->email,
        ])->assertRedirect();

        $this->assertDatabaseHas('users', ['id' => $target->id, 'name' => 'Nama Sah']);
    }

    public function test_actor_location_access_is_queried_at_most_once_per_request(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$location]);
        $this->makeUser($business, [], [$location]);

        // Hitung hanya query yang mengambil daftar lokasi AKTOR, yaitu query
        // yang difilter langsung oleh user_id aktor. Query eager-load lokasi
        // milik baris user lain dalam daftar bukan hitungan akses aktor.
        $actorQueries = 0;
        $actorId = $owner->id;

        DB::listen(function ($query) use (&$actorQueries, $actorId): void {
            if (! str_contains($query->sql, 'user_location_access')) {
                return;
            }

            // Query akses aktor: where user_id = ? tanpa IN (subquery daftar).
            $isActorFetch = str_contains($query->sql, '"user_location_access"."user_id" = ?')
                || str_contains($query->sql, '`user_location_access`.`user_id` = ?');

            if ($isActorFetch && in_array($actorId, $query->bindings, true)) {
                $actorQueries++;
            }
        });

        $this->actAsAuthenticated($owner)->get('/users')->assertOk();

        $this->assertSame(
            1,
            $actorQueries,
            "Query akses lokasi aktor dijalankan {$actorQueries} kali, seharusnya 1"
        );
    }

    public function test_next_request_recomputes_location_access(): void
    {
        $business = $this->makeBusiness();
        $locationA = $this->makeLocation($business);
        $locationB = $this->makeLocation($business);

        [$owner] = $this->makeOwner($business, [$locationA]);

        $first = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $idsFirst = collect($first->viewData('page')['props']['locations'])->pluck('id');
        $this->assertTrue($idsFirst->contains($locationA->id));

        // Beri akses lokasi kedua langsung di database.
        $owner->locations()->attach($locationB->id, [
            'id' => (string) Str::orderedUuid(),
            'created_at' => now(),
        ]);

        $second = $this->actAsAuthenticated($owner->fresh())->get('/users')->assertOk();
        $idsSecond = collect($second->viewData('page')['props']['locations'])->pluck('id');

        $this->assertTrue($idsSecond->contains($locationB->id), 'Akses baru tidak terbaca pada request berikutnya');
    }

    public function test_location_access_does_not_leak_between_users(): void
    {
        $business = $this->makeBusiness();
        $locationA = $this->makeLocation($business);
        $locationB = $this->makeLocation($business);

        [$ownerA] = $this->makeOwner($business, [$locationA]);
        [$ownerB] = $this->makeOwner($business, [$locationB]);

        $resA = $this->actAsAuthenticated($ownerA)->get('/users')->assertOk();
        $locsA = collect($resA->viewData('page')['props']['locations'])->pluck('id');

        $resB = $this->actAsAuthenticated($ownerB->fresh())->get('/users')->assertOk();
        $locsB = collect($resB->viewData('page')['props']['locations'])->pluck('id');

        $this->assertTrue($locsA->contains($locationA->id));
        $this->assertFalse($locsA->contains($locationB->id));
        $this->assertTrue($locsB->contains($locationB->id));
        $this->assertFalse($locsB->contains($locationA->id));
    }

    public function test_inertia_props_do_not_expose_password_hash(): void
    {
        $business = $this->makeBusiness();
        $location = $this->makeLocation($business);
        [$owner] = $this->makeOwner($business, [$location]);

        $response = $this->actAsAuthenticated($owner)->get('/users')->assertOk();
        $payload = json_encode($response->viewData('page')['props']);

        $this->assertStringNotContainsString('password_hash', (string) $payload);
        $this->assertStringNotContainsString('$2y$', (string) $payload);
    }
}
