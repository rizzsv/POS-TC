<?php

namespace Database\Seeders;

use App\Models\Business;
use App\Models\Permission;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Permission FT-18 dan pemetaannya ke role Owner.
 *
 * Project Owner mengizinkan pembuatan `reports.view` dan `reports.export`
 * (2026-12-09). Keduanya hanya diberikan kepada role Owner.
 *
 * Dipisah menjadi dua kode karena aksinya berbeda: membaca laporan tidak
 * otomatis berarti boleh menarik seluruh data ke berkas. `reports.export`
 * adalah izin yang lebih sempit cakupannya pada waktu, bukan pada data —
 * ekspor memindahkan data ke luar aplikasi.
 *
 * HPP dan margin tidak punya permission sendiri: mengikuti keputusan FT-17
 * bahwa kolom HPP dan laba mengikuti izin baca laporan yang memuatnya. Kedua
 * role pemegang izin ini adalah Owner, sehingga keduanya melihat HPP.
 *
 * Baseline: hanya role Owner. Tidak ada role lain yang diberi akses otomatis,
 * dan relasi role-permission lain tidak diubah.
 *
 * Idempotent: aman dijalankan berulang.
 */
class ReportPermissionSeeder extends Seeder
{
    /**
     * @var array<int, array{code: string, module: string, description: string}>
     */
    public const PERMISSIONS = [
        ['code' => 'reports.view', 'module' => 'reports', 'description' => 'Melihat tujuh laporan usaha beserta HPP dan margin'],
        ['code' => 'reports.export', 'module' => 'reports', 'description' => 'Mengekspor laporan ke CSV, XLSX, dan PDF'],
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
                .count($rows).' permission FT-18 ditambahkan.'
            );
        }
    }
}
