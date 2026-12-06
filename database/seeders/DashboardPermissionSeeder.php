<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Permission FT-17 dan pemetaannya ke role Owner.
 *
 * Project Owner mengizinkan `dashboard.view` (2026-12-09). Dashboard membaca
 * agregat dari seluruh modul transaksi, sehingga tidak ada permission lama
 * yang secara semantik sah untuknya: `sales.manage` mengurus transaksi
 * penjualan, bukan ringkasannya.
 *
 * Nama `.view` dipakai, bukan `.manage`, karena dashboard murni baca: tidak
 * ada operasi tulis yang dilindunginya. Ini mengikuti `products.view` dan
 * `users.view` yang sudah ada.
 *
 * Akses HPP dan margin mengikuti `dashboard.view` yang sama (keputusan Owner):
 * tidak ada `dashboard.hpp` terpisah. Saat ini hanya role Owner yang menerima
 * permission ini, jadi hanya Owner yang dapat melihat HPP dan margin.
 *
 * Baseline: hanya role Owner. Tidak ada role lain yang diberi akses otomatis,
 * dan relasi role-permission lain tidak diubah.
 *
 * Idempotent: aman dijalankan berulang.
 */
class DashboardPermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'dashboard.view', 'module' => 'dashboard', 'description' => 'Melihat dashboard dan indikator usaha beserta HPP dan margin'],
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
                .count($rows).' permission FT-17 ditambahkan.'
            );
        }
    }
}
