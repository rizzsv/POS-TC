<?php

namespace Tests\Postgres;

use App\Models\Business;
use App\Models\Location;
use App\Models\Permission;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Invarian ledger persediaan FT-07 pada PostgreSQL asli.
 *
 * Test ini membuktikan bahwa proteksi berada di **database**, bukan hanya di
 * service: perintah ditulis sebagai SQL mentah agar jalur Eloquent tidak dapat
 * "menolong" lulusnya test.
 */
class InventoryLedgerIntegrityTest extends TestCase
{
    use DatabaseTruncation;

    /**
     * @return array<string, string>
     */
    protected function suiteEnvironment(): array
    {
        return [
            'APP_ENV' => 'testing',
            'DB_CONNECTION' => 'pgsql',
            'DB_DATABASE' => 'temancanggih_test',
            'DB_URL' => '',
            'SESSION_DRIVER' => 'array',
            'CACHE_STORE' => 'array',
            'QUEUE_CONNECTION' => 'sync',
            'MAIL_MAILER' => 'array',
            'BCRYPT_ROUNDS' => '4',
        ];
    }

    // ------------------------------------------------------------ I1 append

    public function test_update_on_stock_movement_is_rejected_by_database(): void
    {
        $movement = $this->seedMovement('8');

        $this->expectExceptionMessage('append-only');

        DB::update('update stock_movements set quantity_delta = 99 where id = ?', [$movement->id]);
    }

    public function test_delete_on_stock_movement_is_rejected_by_database(): void
    {
        $movement = $this->seedMovement('8');

        $this->expectExceptionMessage('append-only');

        DB::delete('delete from stock_movements where id = ?', [$movement->id]);
    }

    /**
     * TRUNCATE tidak diproteksi trigger; keterbatasan ini diakui eksplisit.
     *
     * `TRUNCATE` tidak memicu trigger baris, dan trigger statement terpisah
     * menggagalkan seluruh suite test karena `DatabaseTruncation` memakai
     * `TRUNCATE ... CASCADE` di bawah `SET CONSTRAINTS ALL DEFERRED`. Test ini
     * mengunci keputusan tersebut agar tidak berubah tanpa disadari: TRUNCATE
     * memang bisa berjalan, dan perlindungan sebenarnya ada pada DELETE/UPDATE
     * plus tidak adanya jalur kode yang memanggil TRUNCATE.
     */
    public function test_truncate_is_not_protected_by_design(): void
    {
        $this->assertFalse(
            DB::selectOne("select 1 from pg_trigger where tgname = 'stock_movements_append_only_truncate'") !== null,
            'Trigger TRUNCATE sengaja tidak dipasang; lihat migration append-only.',
        );

        $triggers = DB::select(
            "select tgname from pg_trigger where tgrelid = 'stock_movements'::regclass and tgname like 'stock_movements_append_only%'",
        );

        $this->assertSame(
            ['stock_movements_append_only_row'],
            array_column(array_map(static fn ($r): array => (array) $r, $triggers), 'tgname'),
            'Hanya trigger baris (UPDATE/DELETE) yang dipasang.',
        );
    }

    public function test_movement_survives_rejected_update(): void
    {
        $movement = $this->seedMovement('8');

        try {
            DB::update('update stock_movements set quantity_delta = 99 where id = ?', [$movement->id]);
        } catch (\Throwable) {
            // ditolak oleh trigger; nilai harus tetap seperti semula
        }

        $this->assertSame('8.000000', (string) $movement->fresh()->quantity_delta);
    }

    public function test_eloquent_cannot_bypass_append_only(): void
    {
        $movement = $this->seedMovement('8');

        $this->expectExceptionMessage('append-only');

        $movement->forceFill(['quantity_delta' => '99'])->save();
    }

    /**
     * Negative control I1: membuktikan test di atas benar-benar mendeteksi
     * proteksi yang hilang.
     *
     * Trigger dinonaktifkan **di dalam test ini**, bukan sebelum PHPUnit
     * dijalankan. Alasannya ditemukan saat menyusun kontrol ini:
     * `DatabaseTruncation` menjalankan `DROP TABLE ... CASCADE` lalu membuat
     * ulang seluruh skema dari migration, sehingga trigger yang dinonaktifkan
     * dari luar test akan hilang bersama tabelnya dan diganti trigger baru
     * yang aktif. Menonaktifkan dari luar karena itu tidak pernah menguji apa
     * pun.
     *
     * Di dalam test, tabel sudah ada dan tidak akan di-drop lagi, sehingga
     * proteksi dapat dilemahkan secara terukur. Trigger selalu dipulihkan di
     * blok `finally`, dan pemulihannya diverifikasi.
     */
    public function test_negative_control_update_passes_when_trigger_disabled(): void
    {
        $movement = $this->seedMovement('8');

        // Kondisi awal: proteksi aktif, UPDATE ditolak.
        $this->assertAppendOnlyRowTriggerActive();
        $this->assertUpdateIsRejected($movement);

        DB::statement('ALTER TABLE stock_movements DISABLE TRIGGER stock_movements_append_only_row');

        try {
            // Kontrol: dengan proteksi mati, UPDATE yang sama justru berhasil.
            // Inilah bukti bahwa test di atas gagal ketika proteksi hilang.
            DB::update('update stock_movements set quantity_delta = 99 where id = ?', [$movement->id]);

            $this->assertSame(
                '99.000000',
                (string) $movement->fresh()->quantity_delta,
                'Tanpa trigger, UPDATE harus berhasil. Bila ini gagal, test positif tidak menguji trigger.',
            );
        } finally {
            DB::statement('ALTER TABLE stock_movements ENABLE TRIGGER stock_movements_append_only_row');
        }

        // Proteksi pulih dan kembali menolak UPDATE.
        $this->assertAppendOnlyRowTriggerActive();
        $this->assertUpdateIsRejected($movement->fresh());
    }

    private function assertUpdateIsRejected(StockMovement $movement): void
    {
        try {
            DB::update('update stock_movements set quantity_delta = 42 where id = ?', [$movement->id]);
        } catch (\Throwable $e) {
            $this->assertStringContainsString('append-only', $e->getMessage());

            return;
        }

        $this->fail('UPDATE seharusnya ditolak trigger append-only.');
    }

    // ------------------------------------------------------------ eksekusi

    /**
     * Menyiapkan satu mutasi stok nyata lewat service produksi.
     */
    private function seedMovement(string $quantity): StockMovement
    {
        [$business, $user, $location, $product] = $this->fixture();

        app(InventoryService::class)->initializeOpeningStock(
            $user,
            $location,
            [[
                'product_id' => $product->id,
                'quantity' => $quantity,
                'inventory_value' => '1600.0000',
                'physical_date' => now()->format('Y-m-d'),
            ]],
            'key-'.Str::random(8),
        );

        return StockMovement::query()->where('product_id', $product->id)->sole();
    }

    /**
     * @return array{0: Business, 1: User, 2: Location, 3: Product}
     */
    private function fixture(): array
    {
        $business = $this->business();
        $user = $this->user($business);
        $location = $this->location($business);

        // Akses lokasi diberikan setelah user ada: `user_location_access`
        // merujuk user dan lokasi sekaligus.
        DB::table('user_location_access')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $user->id,
            'location_id' => $location->id,
            'created_at' => now(),
        ]);

        $unit = Unit::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'PCS',
            'name' => 'PCS',
            'allows_decimal' => false,
        ]);

        $product = Product::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'base_unit_id' => $unit->id,
            'sku' => 'AO-'.Str::upper(Str::random(6)),
            'name' => 'Produk Append Only',
            'minimum_stock' => 0,
            'is_active' => true,
        ]);

        return [$business, $user, $location, $product];
    }

    private function business(): Business
    {
        return Business::query()->create([
            'id' => (string) Str::orderedUuid(),
            'code' => 'BIZ-'.Str::upper(Str::random(8)),
            'name' => 'Business '.Str::random(4),
            'currency_code' => 'IDR',
            'timezone' => 'Asia/Jakarta',
            'is_active' => true,
        ]);
    }

    private function user(Business $business, array $codes = ['products.view', 'products.update']): User
    {
        $role = Role::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Role '.Str::random(4),
        ]);

        $user = User::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'name' => 'Pengguna',
            'email' => Str::uuid().'@example.test',
            'password_hash' => bcrypt('secret'),
            'is_active' => true,
            'access_version' => 1,
        ]);

        DB::table('user_roles')->insert([
            'id' => (string) Str::orderedUuid(),
            'user_id' => $user->id,
            'role_id' => $role->id,
            'created_at' => now(),
        ]);

        foreach ($codes as $code) {
            $permission = Permission::query()->firstOrCreate(
                ['code' => $code],
                [
                    'id' => (string) Str::orderedUuid(),
                    'module' => Str::before($code, '.'),
                    'description' => $code,
                ],
            );

            DB::table('role_permissions')->insert([
                'id' => (string) Str::orderedUuid(),
                'role_id' => $role->id,
                'permission_id' => $permission->id,
                'created_at' => now(),
            ]);
        }

        return $user;
    }

    private function location(Business $business): Location
    {
        return Location::query()->create([
            'id' => (string) Str::orderedUuid(),
            'business_id' => $business->id,
            'code' => 'LOC-'.Str::upper(Str::random(4)),
            'name' => 'Lokasi',
            'is_active' => true,
        ]);
    }
}
