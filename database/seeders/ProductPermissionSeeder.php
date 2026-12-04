<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Katalog permission FT-02 dan pemetaannya ke role Owner.
 *
 * Project Owner secara eksplisit mengizinkan penambahan permission FT-02.
 * Pengecualian ini tidak mengubah permission, role, maupun relasi
 * role-permission milik FT-01.
 *
 * Baseline: hanya role Owner yang menerima permission FT-02. Tidak ada role
 * lain yang diberi akses otomatis, dan `users.*` tidak dipakai sebagai
 * pengganti.
 *
 * Idempotent: aman dijalankan berulang. Permission yang sudah ada tidak
 * diubah; relasi yang sudah ada tidak diduplikasi.
 */
class ProductPermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'products.view', 'module' => 'products', 'description' => 'Melihat daftar dan detail produk'],
        ['code' => 'products.create', 'module' => 'products', 'description' => 'Membuat produk baru'],
        ['code' => 'products.update', 'module' => 'products', 'description' => 'Memperbarui data produk'],
        ['code' => 'products.delete', 'module' => 'products', 'description' => 'Menghapus produk yang belum direferensikan'],
        ['code' => 'categories.manage', 'module' => 'categories', 'description' => 'Mengelola master kategori'],
        ['code' => 'units.manage', 'module' => 'units', 'description' => 'Mengelola master satuan'],
    ];

    public function run(): void
    {
        $permissionIds = [];

        foreach (self::PERMISSIONS as $permission) {
            $row = Permission::query()->firstOrCreate(
                ['code' => $permission['code']],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => $permission['module'],
                    'description' => $permission['description'],
                ],
            );

            $permissionIds[$permission['code']] = $row->id;
        }

        $ownerRoles = Role::query()
            ->where('name', Role::OWNER)
            ->whereIn('business_id', Business::query()->select('id'))
            ->get();

        foreach ($ownerRoles as $role) {
            $existing = DB::table('role_permissions')
                ->where('role_id', $role->id)
                ->pluck('permission_id')
                ->all();

            $rows = [];

            foreach ($permissionIds as $permissionId) {
                if (in_array($permissionId, $existing, true)) {
                    continue;
                }

                $rows[] = [
                    'id' => (string) Str::orderedUuid(),
                    'role_id' => $role->id,
                    'permission_id' => $permissionId,
                    'created_at' => now(),
                ];
            }

            if ($rows !== []) {
                DB::table('role_permissions')->insert($rows);
            }

            $this->command?->info(
                "Role Owner pada business {$role->business_id}: "
                .count($rows).' permission FT-02 ditambahkan.'
            );
        }
    }
}
