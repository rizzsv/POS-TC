<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Katalog permission FT-01.
 *
 * Sumber: Developer Handbook FT-01 (kolom Permission pada tabel Ekspektasi API).
 * Handbook masih menandai daftar ini USULAN (temuan T-15); seeder ini memuat
 * hanya permission yang benar-benar dipakai FT-01, bukan katalog seluruh fitur.
 *
 * Seeder idempotent: aman dijalankan berulang.
 */
class PermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'users.view', 'module' => 'users', 'description' => 'Melihat daftar dan detail pengguna'],
        ['code' => 'users.create', 'module' => 'users', 'description' => 'Membuat pengguna baru'],
        ['code' => 'users.update', 'module' => 'users', 'description' => 'Memperbarui data pengguna'],
        ['code' => 'users.manage_access', 'module' => 'users', 'description' => 'Mengelola role dan akses lokasi pengguna'],
    ];

    public function run(): void
    {
        foreach (self::PERMISSIONS as $permission) {
            Permission::query()->firstOrCreate(
                ['code' => $permission['code']],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => $permission['module'],
                    'description' => $permission['description'],
                ],
            );
        }
    }
}
