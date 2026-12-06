<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Katalog permission FT-03 dan pemetaannya ke role Owner.
 *
 * Project Owner secara eksplisit mengizinkan penambahan tepat empat permission
 * FT-03 (keputusan tertanggal 2026-12-05). Pengecualian ini tidak mengubah
 * permission, role, maupun relasi role-permission milik FT-01 dan FT-02.
 *
 * Satu permission `*.manage` per master data, mengikuti pola
 * `categories.manage` dan `units.manage` yang sudah ada: melihat dan mengelola
 * master adalah satu hak akses yang sama.
 *
 * Baseline: hanya role Owner yang menerima permission FT-03. Tidak ada role
 * lain yang diberi akses otomatis.
 *
 * Idempotent: aman dijalankan berulang. Permission yang sudah ada tidak
 * diubah; relasi yang sudah ada tidak diduplikasi.
 */
class PartnerPermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'suppliers.manage', 'module' => 'suppliers', 'description' => 'Mengelola master pemasok'],
        ['code' => 'accounts.manage', 'module' => 'accounts', 'description' => 'Mengelola master kas dan bank'],
        ['code' => 'expense_categories.manage', 'module' => 'expense_categories', 'description' => 'Mengelola master kategori biaya'],
        ['code' => 'payment_methods.manage', 'module' => 'payment_methods', 'description' => 'Mengelola master metode pembayaran'],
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
                .count($rows).' permission FT-03 ditambahkan.'
            );
        }
    }
}
