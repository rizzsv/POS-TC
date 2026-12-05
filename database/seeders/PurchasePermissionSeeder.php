<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Permission FT-05 dan pemetaannya ke role Owner.
 *
 * Project Owner secara eksplisit mengizinkan satu permission `purchases.manage`
 * sebagai pengecualian terhadap penguncian RBAC Handbook v2.0 (keputusan
 * tertanggal 2026-12-07). Alasannya: tidak ada permission lama yang secara
 * semantik sah untuk membuat transaksi pembelian — `products.*` mengurus master
 * barang, `suppliers.manage`/`accounts.manage` mengurus master referensi,
 * keduanya bukan pembelian.
 *
 * Baseline: hanya role Owner yang menerima permission ini. Tidak ada role lain
 * yang diberi akses otomatis, dan relasi role-permission lain tidak diubah.
 *
 * Idempotent: aman dijalankan berulang. Permission yang sudah ada tidak
 * diubah; relasi yang sudah ada tidak diduplikasi.
 */
class PurchasePermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'purchases.manage', 'module' => 'purchases', 'description' => 'Mencatat pembelian satu langkah beserta barang masuk'],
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
                .count($rows).' permission FT-05 ditambahkan.'
            );
        }
    }
}
