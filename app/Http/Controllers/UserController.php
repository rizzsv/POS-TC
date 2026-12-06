<?php

namespace App\Http\Controllers;

use App\Exceptions\DomainException;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserAccessRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Models\Location;
use App\Models\Role;
use App\Models\User;
use App\Services\OwnerGuard;
use App\Services\RequestAccessContext;
use App\Services\SessionRevocationService;
use App\Services\UserAccessService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly UserAccessService $access,
        private readonly OwnerGuard $ownerGuard,
        private readonly SessionRevocationService $revocation,
        private readonly RequestAccessContext $context,
    ) {}

    public function index(Request $request): Response
    {
        /** @var User $actor */
        $actor = $request->user();

        $allowedLocationIds = $this->context->allowedLocationIds($request, $actor);

        // Business scope dari sesi, bukan dari input klien. Eager load untuk
        // menghindari N+1 pada daftar.
        //
        // Location scope: tampilkan pengguna yang memiliki akses ke lokasi aktor,
        // ditambah pengguna yang belum memiliki akses lokasi sama sekali. Tanpa
        // pengecualian kedua, pengguna yang baru dibuat tidak pernah muncul di
        // daftar sehingga admin mengira pembuatan gagal.
        $users = User::query()
            ->where('business_id', $actor->business_id)
            ->with(['roles:id,name,business_id', 'locations:id,name'])
            ->when($allowedLocationIds !== [], fn ($q) => $q->where(
                fn ($inner) => $inner
                    ->whereDoesntHave('locations')
                    ->orWhereHas('locations', fn ($l) => $l->whereIn('locations.id', $allowedLocationIds))
            ))
            ->orderBy('name')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'is_active' => $u->is_active,
                'roles' => $u->roles->pluck('name'),
                'locations' => $u->locations->pluck('name'),
            ]);

        return Inertia::render('users/Index', [
            'users' => $users,
            'roles' => Role::query()
                ->where('business_id', $actor->business_id)
                ->orderBy('name')
                ->get(['id', 'name']),
            'locations' => Location::query()
                ->where('business_id', $actor->business_id)
                ->whereIn('id', $allowedLocationIds)
                ->orderBy('name')
                ->get(['id', 'name']),
            'can' => [
                'create' => $actor->hasPermission('users.create'),
                'update' => $actor->hasPermission('users.update'),
                'manage_access' => $actor->hasPermission('users.manage_access'),
            ],
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        DB::transaction(function () use ($request, $actor): void {
            $user = User::create([
                'business_id' => $actor->business_id,
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password_hash' => $request->string('password')->toString(),
                'phone' => $request->input('phone'),
                'is_active' => $request->boolean('is_active', true),
            ]);

            $this->access->syncRoles($actor, $user, $request->input('role_ids', []));
            $this->access->syncLocationAccess(
                $actor,
                $user,
                $request->input('location_ids', []),
                $this->context->allowedLocationIds($request, $actor),
            );
        });

        return redirect()->route('users.index');
    }

    public function update(UpdateUserRequest $request, string $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = $this->findScopedUser($actor, $user, 'update');

        $attributes = [
            'name' => $request->string('name')->toString(),
            'email' => $request->string('email')->toString(),
            'phone' => $request->input('phone'),
        ];

        $deactivating = $request->has('is_active') && ! $request->boolean('is_active');

        if ($deactivating) {
            if (! Gate::forUser($actor)->allows('deactivate', $target)) {
                throw DomainException::lastOwner();
            }

            $attributes['is_active'] = false;
        } elseif ($request->has('is_active')) {
            $attributes['is_active'] = true;
        }

        $statusChanged = $request->has('is_active')
            && $request->boolean('is_active') !== (bool) $target->is_active;

        DB::transaction(function () use ($target, $attributes, $request, $deactivating, $statusChanged): void {
            if ($deactivating) {
                $this->ownerGuard->assertOwnerRemainsAfterRemoval($target);
            }

            $target->update($attributes);

            if ($request->filled('password')) {
                $target->forceFill([
                    'password_hash' => $request->string('password')->toString(),
                ])->save();
            }

            // Status atau kredensial berubah: session lama harus dicabut.
            if ($statusChanged || $request->filled('password')) {
                $this->revocation->revokeFor($target);
            }
        });

        return redirect()->route('users.index');
    }

    public function updateAccess(UpdateUserAccessRequest $request, string $user): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $target = $this->findScopedUser($actor, $user, 'manageAccess');

        if ($request->has('role_ids')) {
            $this->access->syncRoles($actor, $target, $request->input('role_ids', []));
        }

        if ($request->has('location_ids')) {
            $this->access->syncLocationAccess(
                $actor,
                $target,
                $request->input('location_ids', []),
                $this->context->allowedLocationIds($request, $actor),
            );
        }

        return redirect()->route('users.index');
    }

    /**
     * Cari user dalam business aktor, lalu tegakkan policy per objek.
     *
     * ID di luar business menghasilkan 404 agar keberadaan objek lintas
     * business tidak bocor. Policy memastikan aktor juga memiliki permission
     * untuk aksi pada objek tersebut — middleware route saja tidak cukup.
     */
    private function findScopedUser(User $actor, string $id, string $ability = 'view'): User
    {
        $user = User::query()
            ->where('business_id', $actor->business_id)
            ->whereKey($id)
            ->first();

        if ($user === null) {
            throw DomainException::crossBusiness();
        }

        if (! Gate::forUser($actor)->allows($ability, $user)) {
            throw DomainException::crossBusiness();
        }

        return $user;
    }
}
