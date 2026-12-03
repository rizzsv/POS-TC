#!/bin/sh
# Menyiapkan fixture e2e FT-01 di database development.
# Idempoten: aman dijalankan berulang. Hanya membuat data berawalan E2E-.
#
# Tidak pernah menyentuh temancanggih_test maupun data milik pengguna lain.

docker compose exec -T app php artisan tinker --execute='
$b = App\Models\Business::withTrashed()->firstOrCreate(
    ["code" => "E2E-BIZ"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "name" => "Toko E2E"]
);
if ($b->trashed()) { $b->restore(); }

$ownerRole = App\Models\Role::firstOrCreate(
    ["business_id" => $b->id, "name" => "Owner"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "is_system_role" => true]
);
$kasirRole = App\Models\Role::firstOrCreate(
    ["business_id" => $b->id, "name" => "Kasir"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "is_system_role" => false]
);

foreach (["users.view", "users.create", "users.update", "users.manage_access"] as $c) {
    $perm = App\Models\Permission::firstOrCreate(
        ["code" => $c],
        ["id" => (string) Illuminate\Support\Str::orderedUuid(), "module" => "users"]
    );
    DB::table("role_permissions")->updateOrInsert(
        ["role_id" => $ownerRole->id, "permission_id" => $perm->id],
        ["id" => (string) Illuminate\Support\Str::orderedUuid(), "created_at" => now()]
    );
}

$l1 = App\Models\Location::firstOrCreate(
    ["business_id" => $b->id, "name" => "Gudang Utama"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "code" => "E2E-L1"]
);
$l2 = App\Models\Location::firstOrCreate(
    ["business_id" => $b->id, "name" => "Gudang Cabang"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "code" => "E2E-L2"]
);

$mk = function ($email, $name) use ($b) {
    $u = App\Models\User::withTrashed()->where("email", $email)->first();
    if ($u) { if ($u->trashed()) { $u->restore(); } }
    else {
        $u = App\Models\User::create([
            "business_id" => $b->id, "name" => $name, "email" => $email,
            "password_hash" => "password123", "is_active" => true,
        ]);
    }
    $u->forceFill(["is_active" => true, "access_version" => 1])->save();
    return $u;
};

$owner = $mk("owner@e2e.test", "Owner E2E");
$kasir = $mk("kasir@e2e.test", "Kasir E2E");

foreach ([[$owner, $ownerRole, [$l1, $l2]], [$kasir, $kasirRole, [$l1]]] as $spec) {
    [$u, $r, $locs] = $spec;
    DB::table("user_roles")->updateOrInsert(
        ["user_id" => $u->id, "role_id" => $r->id],
        ["id" => (string) Illuminate\Support\Str::orderedUuid(), "created_at" => now()]
    );
    foreach ($locs as $l) {
        DB::table("user_location_access")->updateOrInsert(
            ["user_id" => $u->id, "location_id" => $l->id],
            ["id" => (string) Illuminate\Support\Str::orderedUuid(), "created_at" => now()]
        );
    }
}

$b2 = App\Models\Business::withTrashed()->firstOrCreate(
    ["code" => "E2E-BIZ-2"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "name" => "Toko E2E B"]
);
if ($b2->trashed()) { $b2->restore(); }
$owner2Role = App\Models\Role::firstOrCreate(
    ["business_id" => $b2->id, "name" => "Owner"],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "is_system_role" => true]
);
$owner2 = App\Models\User::withTrashed()->where("email", "ownerb@e2e.test")->first();
if (! $owner2) {
    $owner2 = App\Models\User::create([
        "business_id" => $b2->id, "name" => "Owner B", "email" => "ownerb@e2e.test",
        "password_hash" => "password123", "is_active" => true,
    ]);
}
$owner2->forceFill(["is_active" => true, "access_version" => 1])->save();
DB::table("user_roles")->updateOrInsert(
    ["user_id" => $owner2->id, "role_id" => $owner2Role->id],
    ["id" => (string) Illuminate\Support\Str::orderedUuid(), "created_at" => now()]
);

echo "FIXTURE_READY";
'
