<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Penyesuaian minimum agar model cocok dengan skema ERD FT-01:
 * primary key UUID, kolom `password_hash`, tanpa `remember_token`.
 */
#[Fillable(['business_id', 'name', 'email', 'password_hash', 'phone', 'is_active'])]
#[Hidden(['password_hash'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasUuids, Notifiable, SoftDeletes;

    /**
     * ERD tidak mendefinisikan kolom remember_token.
     *
     * @var string
     */
    protected $rememberTokenName = '';

    /**
     * Laravel memakai `password` secara default; skema ERD memakai `password_hash`.
     */
    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    /**
     * @return BelongsTo<Business, $this>
     */
    public function business(): BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot(['id', 'assigned_by', 'created_at']);
    }

    /**
     * Lokasi yang secara eksplisit diberikan kepada pengguna.
     *
     * Akses ke business tidak otomatis memberikan akses ke seluruh lokasi.
     */
    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'user_location_access')
            ->withPivot(['id', 'granted_by', 'created_at']);
    }

    /**
     * Kumpulan kode permission efektif pengguna, diturunkan dari role aktifnya.
     *
     * Tidak di-cache di properti instance agar perubahan role/permission pada
     * request yang sama tidak menghasilkan hak akses stale.
     *
     * @return array<string, true>
     */
    public function permissionMap(): array
    {
        $codes = Permission::query()
            ->whereHas('roles.users', fn ($q) => $q->whereKey($this->getKey()))
            ->pluck('code');

        $map = [];
        foreach ($codes as $code) {
            $map[$code] = true;
        }

        return $map;
    }

    public function hasPermission(string $code): bool
    {
        return isset($this->permissionMap()[$code]);
    }

    /**
     * @param  array<int, string>  $codes
     */
    public function hasAnyPermission(array $codes): bool
    {
        $map = $this->permissionMap();

        foreach ($codes as $code) {
            if (isset($map[$code])) {
                return true;
            }
        }

        return false;
    }

    public function hasRole(string $name, ?string $businessId = null): bool
    {
        $query = $this->roles()->where('roles.name', $name);

        if ($businessId !== null) {
            $query->where('roles.business_id', $businessId);
        }

        return $query->exists();
    }

    /**
     * ID lokasi yang boleh diakses pengguna pada business-nya.
     *
     * @return array<int, string>
     */
    public function allowedLocationIds(): array
    {
        return $this->locations()
            ->where('locations.business_id', $this->business_id)
            ->pluck('locations.id')
            ->all();
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'access_version' => 'integer',
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password_hash' => 'hashed',
        ];
    }
}
